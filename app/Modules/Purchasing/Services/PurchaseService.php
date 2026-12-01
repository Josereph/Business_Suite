<?php

namespace App\Modules\Purchasing\Services;

use App\Core\Audit\AuditLogger;
use App\Core\Documents\DocumentNumberer;
use App\Core\Entitlements\EntitlementService;
use App\Core\Money\Dec;
use App\Core\Support\BusinessDate;
use App\Core\Support\UserFacingException;
use App\Modules\Branches\Models\Branch;
use App\Modules\Catalog\Models\Product;
use App\Modules\Inventory\Services\InventoryService;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payables\Models\Payable;
use App\Modules\Purchasing\Models\Purchase;
use App\Modules\Purchasing\Models\PurchaseLine;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseOrderLine;
use App\Modules\Purchasing\Models\SupplierReturn;
use App\Modules\Purchasing\Models\SupplierReturnLine;
use App\Modules\Treasury\Models\CashSession;
use App\Modules\Treasury\Models\PaymentMethod;
use App\Modules\Treasury\Services\CashService;
use App\Modules\Treasury\Services\MoneyLedger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Órdenes de compra, recepción de compras y devoluciones a proveedores.
 *
 * - Recepción: entra al inventario al costo con gastos de compra prorrateados
 *   por valor (Fase 0 §2); actualiza el costo promedio ponderado.
 * - Recibido nunca mayor que lo ordenado (CHECK en MySQL y validación).
 * - Una compra se procesa una sola vez (clave de idempotencia y documento único por proveedor).
 * - De contado: sale dinero (si es efectivo, del turno abierto). Al crédito: cuenta por pagar.
 */
class PurchaseService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly DocumentNumberer $numberer,
        private readonly MoneyLedger $ledger,
        private readonly CashService $cash,
        private readonly AuditLogger $audit,
        private readonly EntitlementService $entitlements,
    ) {}

    /** @param list<array{product_id: int, quantity: string, unit_cost: string}> $lines */
    public function createOrder(Branch $branch, Supplier $supplier, array $lines, ?string $expectedDate, ?string $notes): PurchaseOrder
    {
        $this->entitlements->assertOperative();
        $lines = $this->validateLines($lines);

        return DB::transaction(function () use ($branch, $supplier, $lines, $expectedDate, $notes): PurchaseOrder {
            $order = new PurchaseOrder;
            $order->forceFill([
                'branch_id' => $branch->id,
                'supplier_id' => $supplier->id,
                'number' => $this->numberer->next($branch->id, 'purchase_order'),
                'status' => PurchaseOrder::OPEN,
                'expected_date' => $expectedDate,
                'notes' => $notes,
                'total' => Dec::money(Dec::sum(array_map(fn ($l) => Dec::of($l['quantity'])->multipliedBy($l['unit_cost']), $lines))),
                'user_id' => Auth::id(),
            ])->save();

            foreach ($lines as $line) {
                $row = new PurchaseOrderLine;
                $row->forceFill(['purchase_order_id' => $order->id, 'product_id' => $line['product_id'], 'quantity' => $line['quantity'], 'received_quantity' => '0', 'unit_cost' => Dec::price($line['unit_cost'])])->save();
            }

            $this->audit->record('purchase_order.created', $order, null, ['supplier' => $supplier->id, 'total' => $order->total]);

            return $order;
        });
    }

    public function cancelOrder(PurchaseOrder $order, string $reason): void
    {
        DB::transaction(function () use ($order, $reason): void {
            /** @var PurchaseOrder $locked */
            $locked = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);

            if (! in_array($locked->status, [PurchaseOrder::OPEN, PurchaseOrder::PARTIAL], true)) {
                throw new UserFacingException('La orden ya no se puede cancelar.');
            }

            $locked->forceFill(['status' => PurchaseOrder::CANCELLED])->save();
            $this->audit->record('purchase_order.cancelled', $locked, null, null, $reason);
        });
    }

    /**
     * Registra una compra recibida.
     *
     * @param  array{supplier_document?: string|null, supplier_document_date?: string|null, condition: 'cash'|'credit', payment_method?: PaymentMethod|null, extra_costs?: string|null, notes?: string|null, idempotency_key: string, purchase_order?: PurchaseOrder|null}  $data
     * @param  list<array{product_id: int, quantity: string, unit_cost: string, purchase_order_line_id?: int|null}>  $lines
     */
    public function receive(Branch $branch, Supplier $supplier, array $data, array $lines): Purchase
    {
        $this->entitlements->assertOperative();

        if (($existing = Purchase::query()->where('idempotency_key', $data['idempotency_key'])->first()) !== null) {
            return $existing;
        }

        $lines = $this->validateLines($lines);
        $extra = Dec::parse($data['extra_costs'] ?? '0', Dec::MONEY) ?? throw new UserFacingException('Gastos de compra no válidos.');

        if (Dec::of($extra)->isNegative()) {
            throw new UserFacingException('Los gastos de compra no pueden ser negativos.');
        }

        $method = $data['condition'] === 'cash' ? ($data['payment_method'] ?? throw new UserFacingException('Indica cómo se pagó la compra.')) : null;
        $session = $method?->isCash() ? ($this->cash->currentFor((int) Auth::id()) ?? throw new UserFacingException('Para pagar en efectivo abre tu turno de caja.', 409)) : null;
        $products = Product::query()->with('tax')->whereIn('id', array_column($lines, 'product_id'))->get()->keyBy('id');

        try {
            return DB::transaction(function () use ($branch, $supplier, $data, $lines, $extra, $method, $session, $products): Purchase {
                $order = $data['purchase_order'] ?? null;

                if ($order !== null) {
                    /** @var PurchaseOrder $order */
                    $order = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);

                    if (! in_array($order->status, [PurchaseOrder::OPEN, PurchaseOrder::PARTIAL], true) || $order->supplier_id !== $supplier->id) {
                        throw new UserFacingException('La orden de compra no está abierta para este proveedor.', 409);
                    }
                }

                // Cálculo de líneas (costo sin impuesto; el IVA de compra se registra aparte).
                $calc = [];
                $subtotal = BigDecimal::zero();
                foreach ($lines as $line) {
                    $base = Dec::of($line['quantity'])->multipliedBy($line['unit_cost'])->toScale(Dec::MONEY, RoundingMode::HalfUp);
                    $rate = $products[$line['product_id']]->effectiveTaxRate();
                    $tax = $base->multipliedBy($rate)->toScale(Dec::MONEY, RoundingMode::HalfUp);
                    $calc[] = ['base' => $base, 'tax' => $tax, 'rate' => $rate];
                    $subtotal = $subtotal->plus($base);
                }

                // Prorrateo de gastos por valor: costo unitario con gastos (6 decimales).
                $landed = [];
                foreach ($lines as $i => $line) {
                    $share = $subtotal->isZero() ? BigDecimal::zero() : Dec::of($extra)->multipliedBy($calc[$i]['base'])->dividedBy($subtotal, 6, RoundingMode::HalfUp);
                    $landed[$i] = Dec::cost($calc[$i]['base']->plus($share)->dividedBy($line['quantity'], Dec::COST, RoundingMode::HalfUp));
                }

                $taxTotal = Dec::sum(array_column($calc, 'tax'));
                $total = $subtotal->plus($taxTotal)->plus($extra);

                if ($session !== null) {
                    CashSession::query()->lockForUpdate()->findOrFail($session->id);

                    if ($total->isGreaterThan($this->cash->expectedCash($session))) {
                        throw new UserFacingException('No hay suficiente efectivo en la caja para pagar esta compra.');
                    }
                }

                $purchase = new Purchase;
                $purchase->forceFill([
                    'branch_id' => $branch->id,
                    'supplier_id' => $supplier->id,
                    'purchase_order_id' => $order?->id,
                    'number' => $this->numberer->next($branch->id, 'purchase'),
                    'supplier_document' => $data['supplier_document'] ?? null,
                    'supplier_document_date' => $data['supplier_document_date'] ?? null,
                    'condition' => $data['condition'],
                    'due_date' => $data['condition'] === 'credit' ? BusinessDate::now()->addDays((int) $supplier->payment_terms_days)->toDateString() : null,
                    'status' => 'confirmed',
                    'subtotal' => Dec::money($subtotal),
                    'tax_total' => Dec::money($taxTotal),
                    'extra_costs' => $extra,
                    'total' => Dec::money($total),
                    'payment_method_id' => $method?->id,
                    'cash_session_id' => $session?->id,
                    'idempotency_key' => $data['idempotency_key'],
                    'notes' => $data['notes'] ?? null,
                    'user_id' => Auth::id(),
                    'business_date' => BusinessDate::today(),
                ]);

                try {
                    $purchase->save();
                } catch (UniqueConstraintViolationException $e) {
                    if (Purchase::query()->where('idempotency_key', $data['idempotency_key'])->exists()) {
                        throw $e;
                    }

                    throw new UserFacingException('Ese documento del proveedor ya fue registrado.', 409);
                }

                $orderLines = $order !== null ? PurchaseOrderLine::query()->where('purchase_order_id', $order->id)->lockForUpdate()->get()->keyBy('id') : collect();

                foreach ($lines as $i => $line) {
                    $orderLineId = $line['purchase_order_line_id'] ?? null;

                    if ($orderLineId !== null) {
                        /** @var PurchaseOrderLine|null $orderLine */
                        $orderLine = $orderLines->get($orderLineId);

                        if ($orderLine === null || $orderLine->product_id !== $line['product_id']) {
                            throw new UserFacingException('Hay líneas que no pertenecen a la orden de compra.');
                        }

                        $newReceived = Dec::of((string) $orderLine->received_quantity)->plus($line['quantity']);

                        if ($newReceived->isGreaterThan((string) $orderLine->quantity)) {
                            throw new UserFacingException('Se recibiría más de lo ordenado de «'.$products[$line['product_id']]->name.'». Modifica la orden antes de recibir el excedente.', 422);
                        }

                        $orderLine->forceFill(['received_quantity' => Dec::qty($newReceived)])->save();
                    }

                    $row = new PurchaseLine;
                    $row->forceFill([
                        'purchase_id' => $purchase->id, 'purchase_order_line_id' => $orderLineId, 'product_id' => $line['product_id'],
                        'quantity' => $line['quantity'], 'unit_cost' => Dec::price($line['unit_cost']), 'landed_unit_cost' => $landed[$i],
                        'tax_rate' => Dec::round($calc[$i]['rate'], Dec::RATE), 'base' => (string) $calc[$i]['base'], 'tax' => (string) $calc[$i]['tax'],
                        'total' => (string) $calc[$i]['base']->plus($calc[$i]['tax']), 'returned_quantity' => '0',
                    ])->save();

                    Product::query()->whereKey($line['product_id'])->update(['reference_cost' => $landed[$i]]);
                }

                $this->inventory->apply(array_map(fn ($line, $i) => [
                    'branch_id' => $branch->id, 'product_id' => $line['product_id'], 'quantity' => $line['quantity'],
                    'type' => 'purchase', 'unit_cost' => $landed[$i], 'reason' => "Compra #{$purchase->number}",
                ], $lines, array_keys($lines)), 'purchase', $purchase->id);

                if ($order !== null) {
                    $pending = PurchaseOrderLine::query()->where('purchase_order_id', $order->id)->whereColumn('received_quantity', '<', 'quantity')->exists();
                    $order->forceFill(['status' => $pending ? PurchaseOrder::PARTIAL : PurchaseOrder::RECEIVED])->save();
                }

                if ($method !== null) {
                    $this->ledger->record($branch->id, $session?->id, $method, 'out', 'purchase', Dec::money($total), 'purchase', $purchase->id, 1, "Compra #{$purchase->number} a {$supplier->name}");
                } else {
                    $payable = new Payable;
                    $payable->forceFill([
                        'supplier_id' => $supplier->id, 'branch_id' => $branch->id, 'purchase_id' => $purchase->id,
                        'original_amount' => Dec::money($total), 'balance' => Dec::money($total),
                        'issue_date' => $purchase->business_date, 'due_date' => $purchase->due_date, 'status' => Payable::OPEN,
                    ])->save();
                }

                $this->audit->record('purchase.received', $purchase, null, [
                    'supplier' => $supplier->id, 'total' => $purchase->total, 'condition' => $purchase->condition, 'order' => $order?->number,
                ]);

                return $purchase;
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            return Purchase::query()->where('idempotency_key', $data['idempotency_key'])->firstOrFail();
        }
    }

    /**
     * Devolución a proveedor: sale al costo de esa compra y se recalcula el
     * promedio. Reduce la cuenta por pagar de la compra si sigue abierta.
     *
     * @param  array<int, string>  $quantities  purchase_line_id => cantidad
     */
    public function returnToSupplier(Purchase $purchase, array $quantities, string $reason): SupplierReturn
    {
        $this->entitlements->assertOperative();

        return DB::transaction(function () use ($purchase, $quantities, $reason): SupplierReturn {
            $lines = PurchaseLine::query()->where('purchase_id', $purchase->id)->lockForUpdate()->get()->keyBy('id');
            $selected = [];
            $total = BigDecimal::zero();

            foreach ($quantities as $lineId => $raw) {
                $qty = Dec::parse($raw, Dec::QTY);

                if ($qty === null || Dec::isZero($qty)) {
                    continue;
                }

                /** @var PurchaseLine|null $line */
                $line = $lines->get($lineId);
                $available = $line !== null ? Dec::of((string) $line->quantity)->minus((string) $line->returned_quantity) : BigDecimal::zero();

                if ($line === null || Dec::of($qty)->isNegative() || Dec::of($qty)->isGreaterThan($available)) {
                    throw new UserFacingException('No puedes devolver más de lo comprado y aún no devuelto.');
                }

                $value = Dec::of($qty)->multipliedBy((string) $line->unit_cost)->toScale(Dec::MONEY, RoundingMode::HalfUp)
                    ->plus(Dec::of($qty)->multipliedBy((string) $line->unit_cost)->multipliedBy((string) $line->tax_rate)->toScale(Dec::MONEY, RoundingMode::HalfUp));
                $selected[] = ['line' => $line, 'qty' => $qty, 'value' => $value];
                $total = $total->plus($value);
                $line->forceFill(['returned_quantity' => Dec::qty(Dec::of((string) $line->returned_quantity)->plus($qty))])->save();
            }

            if ($selected === []) {
                throw new UserFacingException('Indica al menos una cantidad a devolver.');
            }

            $return = new SupplierReturn;
            $return->forceFill([
                'branch_id' => $purchase->branch_id, 'purchase_id' => $purchase->id,
                'number' => $this->numberer->next($purchase->branch_id, 'supplier_return'),
                'reason' => $reason, 'total' => Dec::money($total), 'user_id' => Auth::id(), 'business_date' => BusinessDate::today(),
            ])->save();

            foreach ($selected as $s) {
                $row = new SupplierReturnLine;
                $row->forceFill([
                    'supplier_return_id' => $return->id, 'purchase_line_id' => $s['line']->id, 'product_id' => $s['line']->product_id,
                    'quantity' => $s['qty'], 'unit_cost' => (string) $s['line']->landed_unit_cost, 'total' => Dec::money($s['value']),
                ])->save();
            }

            $this->inventory->apply(array_map(fn ($s) => [
                'branch_id' => $purchase->branch_id, 'product_id' => $s['line']->product_id, 'quantity' => '-'.$s['qty'],
                'type' => 'supplier_return', 'unit_cost' => (string) $s['line']->landed_unit_cost, 'revalue' => true,
                'reason' => "Devolución a proveedor #{$return->number}",
            ], $selected), 'supplier_return', $return->id);

            $payable = Payable::query()->where('purchase_id', $purchase->id)->where('status', Payable::OPEN)->lockForUpdate()->first();

            if ($payable !== null) {
                $reduce = $total->isGreaterThan((string) $payable->balance) ? Dec::of((string) $payable->balance) : $total;
                $balance = Dec::of((string) $payable->balance)->minus($reduce);
                $payable->forceFill(['balance' => Dec::money($balance), 'status' => $balance->isZero() ? Payable::PAID : Payable::OPEN])->save();
            }

            $this->audit->record('purchase.returned', $return, null, ['purchase' => $purchase->number, 'total' => Dec::money($total)], $reason);

            return $return;
        }, 3);
    }

    /**
     * @param  list<array{product_id: int, quantity: string, unit_cost: string, purchase_order_line_id?: int|null}>  $lines
     * @return list<array{product_id: int, quantity: string, unit_cost: string, purchase_order_line_id?: int|null}>
     */
    private function validateLines(array $lines): array
    {
        if ($lines === []) {
            throw new UserFacingException('Agrega al menos un producto.');
        }

        if (count($lines) !== count(array_unique(array_column($lines, 'product_id')))) {
            throw new UserFacingException('Hay un producto repetido. Júntalo en una sola línea.');
        }

        $products = Product::query()->whereIn('id', array_column($lines, 'product_id'))->where('type', Product::PRODUCT)->pluck('name', 'id');

        foreach ($lines as $i => $line) {
            if (! $products->has($line['product_id'])) {
                throw new UserFacingException('Hay productos no válidos en la compra.');
            }

            $qty = Dec::parse($line['quantity'], Dec::QTY);
            $cost = Dec::parse($line['unit_cost'], Dec::PRICE);

            if ($qty === null || Dec::of($qty)->isNegativeOrZero() || $cost === null || Dec::of($cost)->isNegative()) {
                throw new UserFacingException('Revisa cantidades (mayores que cero) y costos (no negativos) de «'.$products[$line['product_id']].'».');
            }

            $lines[$i]['quantity'] = $qty;
            $lines[$i]['unit_cost'] = $cost;
        }

        return $lines;
    }
}
