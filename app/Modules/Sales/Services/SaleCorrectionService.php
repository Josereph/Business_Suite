<?php

namespace App\Modules\Sales\Services;

use App\Core\Audit\AuditLogger;
use App\Core\Documents\DocumentNumberer;
use App\Core\Entitlements\EntitlementService;
use App\Core\Money\Dec;
use App\Core\Support\BusinessDate;
use App\Core\Support\UserFacingException;
use App\Modules\Inventory\Services\InventoryService;
use App\Modules\Receivables\Models\Receivable;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleItem;
use App\Modules\Sales\Models\SaleReturn;
use App\Modules\Sales\Models\SaleReturnItem;
use App\Modules\Treasury\Models\CashSession;
use App\Modules\Treasury\Models\FinancialMovement;
use App\Modules\Treasury\Services\CashService;
use App\Modules\Treasury\Services\MoneyLedger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Anulaciones y devoluciones de clientes (Fase 0 §2 "Historial": lo
 * confirmado no se edita ni se borra; se corrige con documentos compensatorios).
 */
class SaleCorrectionService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly MoneyLedger $ledger,
        private readonly CashService $cash,
        private readonly DocumentNumberer $numberer,
        private readonly AuditLogger $audit,
        private readonly EntitlementService $entitlements,
    ) {}

    /**
     * Anula una venta completa mientras su turno de caja sigue abierto:
     * reingresa el inventario al costo de la venta, devuelve el dinero y
     * cancela el saldo por cobrar. Después del cierre se usa una devolución.
     */
    public function void(Sale $sale, string $reason): Sale
    {
        $this->entitlements->assertOperative();

        return DB::transaction(function () use ($sale, $reason): Sale {
            /** @var Sale $locked */
            $locked = Sale::query()->lockForUpdate()->findOrFail($sale->id);

            if ($locked->isVoided()) {
                throw new UserFacingException('La venta ya está anulada.', 409);
            }

            if ($locked->returns()->exists()) {
                throw new UserFacingException('La venta tiene devoluciones registradas: no se puede anular.');
            }

            $session = $locked->cash_session_id !== null ? CashSession::query()->lockForUpdate()->find($locked->cash_session_id) : null;

            if ($session === null || ! $session->isOpen()) {
                throw new UserFacingException('El turno de caja de esta venta ya se cerró. Registra una devolución en su lugar.');
            }

            $receivable = Receivable::query()->where('sale_id', $locked->id)->lockForUpdate()->first();

            if ($receivable !== null && Dec::cmp((string) $receivable->balance, (string) $receivable->original_amount) !== 0) {
                throw new UserFacingException('La venta tiene abonos aplicados: no se puede anular. Registra una devolución.');
            }

            /** @var Collection<int, SaleItem> $items */
            $items = SaleItem::query()->where('sale_id', $locked->id)->orderBy('line_no')->get();
            $this->inventory->apply($items->map(fn (SaleItem $i) => [
                'branch_id' => $locked->branch_id, 'product_id' => $i->product_id, 'quantity' => (string) $i->base_quantity,
                'type' => 'sale_void', 'unit_cost' => (string) $i->unit_cost, 'reason' => 'Anulación de venta #'.$locked->displayNumber(),
            ])->values()->all(), 'sale', $locked->id);

            // Cada ingreso de dinero de la venta se revierte con un egreso del mismo método.
            $incomes = FinancialMovement::query()->where('source_type', 'sale')->where('source_id', $locked->id)->where('direction', 'in')->with('paymentMethod')->get();
            foreach ($incomes as $income) {
                $this->ledger->record($locked->branch_id, $session->id, $income->paymentMethod, 'out', 'sale_void', (string) $income->amount, 'sale', $locked->id, $income->seq, 'Anulación de venta #'.$locked->displayNumber());
            }

            $receivable?->forceFill(['balance' => '0', 'status' => Receivable::CANCELLED])->save();

            $locked->forceFill(['status' => Sale::VOIDED, 'voided_at' => now(), 'voided_by' => Auth::id(), 'void_reason' => $reason])->save();
            $this->audit->record('sale.voided', $locked, ['status' => Sale::COMPLETED], ['status' => Sale::VOIDED], $reason);

            return $locked;
        }, 3);
    }

    /**
     * Devolución de cliente (total o parcial).
     *
     * - Cantidad devuelta acumulada ≤ vendida (bloqueo de líneas + CHECK en MySQL).
     * - Buen estado: reingresa al costo guardado en la venta. Dañado: reingresa y sale como merma.
     * - Reembolso: en efectivo desde el turno abierto del usuario, o como abono al saldo por cobrar de la venta.
     *
     * @param  list<array{sale_item_id: int, quantity: string, condition: 'good'|'damaged'}>  $lines
     * @param  'cash'|'credit'  $refundType
     */
    public function returnItems(Sale $sale, array $lines, string $refundType, string $reason, string $idempotencyKey): SaleReturn
    {
        $this->entitlements->assertOperative();

        if (($existing = SaleReturn::query()->where('idempotency_key', $idempotencyKey)->first()) !== null) {
            return $existing;
        }

        if ($lines === []) {
            throw new UserFacingException('Indica al menos un producto a devolver.');
        }

        try {
            return DB::transaction(function () use ($sale, $lines, $refundType, $reason, $idempotencyKey): SaleReturn {
                /** @var Sale $locked */
                $locked = Sale::query()->lockForUpdate()->findOrFail($sale->id);

                if ($locked->isVoided()) {
                    throw new UserFacingException('No se puede devolver una venta anulada.');
                }

                $items = SaleItem::query()->where('sale_id', $locked->id)->lockForUpdate()->get()->keyBy('id');
                $computed = [];
                $total = BigDecimal::zero();

                foreach ($lines as $line) {
                    /** @var SaleItem|null $item */
                    $item = $items->get($line['sale_item_id']);
                    $qty = Dec::parse($line['quantity'], Dec::QTY);

                    if ($item === null || $qty === null || Dec::of($qty)->isNegativeOrZero()) {
                        throw new UserFacingException('Hay líneas de devolución no válidas.');
                    }

                    $available = Dec::of((string) $item->base_quantity)->minus((string) $item->returned_quantity);

                    if (Dec::of($qty)->isGreaterThan($available)) {
                        // CR6: la devolución supera lo disponible para devolver.
                        throw new UserFacingException("No puedes devolver {$qty} de «{$item->name}»: quedan ".Dec::qty($available).' por devolver.', 422);
                    }

                    // Importes proporcionales a lo devuelto (por unidad base).
                    // La última devolución de una línea toma el remanente exacto: la suma de
                    // devoluciones parciales nunca difiere del total vendido por redondeo.
                    $ratio = fn (string $amount) => Dec::of($amount)->multipliedBy($qty)->dividedBy((string) $item->base_quantity, Dec::MONEY, RoundingMode::HalfUp);

                    if (Dec::of($qty)->isEqualTo($available)) {
                        $previous = SaleReturnItem::query()->where('sale_item_id', $item->id)->selectRaw('COALESCE(SUM(total),0) AS t, COALESCE(SUM(tax),0) AS x')->first();
                        $lineTotal = Dec::of((string) $item->total)->minus((string) ($previous?->getAttribute('t') ?? '0'));
                        $lineTax = Dec::of((string) $item->tax)->minus((string) ($previous?->getAttribute('x') ?? '0'));
                    } else {
                        $lineTotal = $ratio((string) $item->total);
                        $lineTax = $ratio((string) $item->tax);
                    }

                    $computed[] = ['item' => $item, 'qty' => $qty, 'condition' => $line['condition'] === 'damaged' ? 'damaged' : 'good', 'total' => $lineTotal, 'tax' => $lineTax];
                    $total = $total->plus($lineTotal);
                    $item->forceFill(['returned_quantity' => Dec::qty(Dec::of((string) $item->returned_quantity)->plus($qty))])->save();
                }

                $session = null;
                $receivable = null;
                $credited = BigDecimal::zero();
                $refunded = BigDecimal::zero();

                if ($refundType === 'credit') {
                    $receivable = Receivable::query()->where('sale_id', $locked->id)->where('status', Receivable::OPEN)->lockForUpdate()->first();

                    if ($receivable === null || Dec::of((string) $receivable->balance)->isLessThan($total)) {
                        throw new UserFacingException('La venta no tiene saldo pendiente suficiente para abonar la devolución. Reembolsa en efectivo.');
                    }

                    $credited = $total;
                } else {
                    // Primero se descuenta lo que el cliente aún debe de esta venta: solo se
                    // entrega en efectivo lo que realmente pagó.
                    $receivable = Receivable::query()->where('sale_id', $locked->id)->where('status', Receivable::OPEN)->lockForUpdate()->first();
                    $owed = $receivable !== null ? Dec::of((string) $receivable->balance) : BigDecimal::zero();
                    $credited = $owed->isGreaterThan($total) ? $total : $owed;
                    $refunded = $total->minus($credited);

                    if ($refunded->isPositive()) {
                        $session = $this->cash->currentFor((int) Auth::id()) ?? throw new UserFacingException('Abre tu turno de caja para reembolsar en efectivo.', 409);

                        if ($session->branch_id !== $locked->branch_id) {
                            throw new UserFacingException('Reembolsa desde un turno de caja de la sucursal donde se vendió.', 409);
                        }

                        CashSession::query()->lockForUpdate()->findOrFail($session->id);

                        if ($refunded->isGreaterThan($this->cash->expectedCash($session))) {
                            throw new UserFacingException('No hay suficiente efectivo en la caja para el reembolso.');
                        }
                    }
                }

                $return = new SaleReturn;
                $return->forceFill([
                    'branch_id' => $locked->branch_id,
                    'sale_id' => $locked->id,
                    'number' => $this->numberer->next($locked->branch_id, 'sale_return'),
                    'reason' => $reason,
                    'refund_type' => $refundType,
                    'payment_method_id' => $session !== null ? $this->cash->cashMethod()->id : null,
                    'cash_session_id' => $session?->id,
                    'total' => Dec::money($total),
                    'refunded_amount' => Dec::money($refunded),
                    'credited_amount' => Dec::money($credited),
                    'idempotency_key' => $idempotencyKey,
                    'user_id' => Auth::id(),
                    'business_date' => BusinessDate::today(),
                ])->save();

                $entries = [];
                foreach ($computed as $c) {
                    $row = new SaleReturnItem;
                    $row->forceFill([
                        'sale_return_id' => $return->id, 'sale_item_id' => $c['item']->id, 'product_id' => $c['item']->product_id,
                        'quantity' => $c['qty'], 'condition' => $c['condition'], 'base' => (string) $c['total']->minus($c['tax']),
                        'tax' => (string) $c['tax'], 'total' => (string) $c['total'], 'unit_cost' => (string) $c['item']->unit_cost,
                    ])->save();

                    $entries[] = [
                        'branch_id' => $locked->branch_id, 'product_id' => $c['item']->product_id, 'quantity' => $c['qty'],
                        'type' => 'customer_return', 'unit_cost' => (string) $c['item']->unit_cost, 'reason' => 'Devolución #'.$return->number,
                    ];

                    if ($c['condition'] === 'damaged') {
                        $entries[] = [
                            'branch_id' => $locked->branch_id, 'product_id' => $c['item']->product_id, 'quantity' => '-'.$c['qty'],
                            'type' => 'waste', 'reason' => 'Producto devuelto dañado (devolución #'.$return->number.')',
                        ];
                    }
                }

                // Entrada y merma en ese orden (mismo producto): el orden se conserva al aplicar.
                $this->inventory->apply($entries, 'sale_return', $return->id);

                if ($session !== null) {
                    $this->ledger->record($locked->branch_id, $session->id, $this->cash->cashMethod(), 'out', 'refund', (string) $refunded, 'sale_return', $return->id, 1, 'Reembolso de devolución #'.$return->number);
                }

                if ($receivable !== null) {
                    $balance = Dec::of((string) $receivable->balance)->minus($credited);
                    $receivable->forceFill(['balance' => Dec::money($balance), 'status' => $balance->isZero() ? Receivable::PAID : Receivable::OPEN])->save();
                }

                $this->audit->record('sale.returned', $return, null, ['sale' => $locked->number, 'total' => Dec::money($total), 'refund_type' => $refundType], $reason);

                return $return;
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            return SaleReturn::query()->where('idempotency_key', $idempotencyKey)->firstOrFail();
        }
    }
}
