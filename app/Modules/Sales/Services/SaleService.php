<?php

namespace App\Modules\Sales\Services;

use App\Core\Audit\AuditLogger;
use App\Core\Authorization\PermissionResolver;
use App\Core\Documents\DocumentNumberer;
use App\Core\Entitlements\EntitlementService;
use App\Core\Money\Dec;
use App\Core\Money\LineCalculator;
use App\Core\Support\BusinessDate;
use App\Core\Support\UserFacingException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Catalog\Models\Presentation;
use App\Modules\Catalog\Models\Product;
use App\Modules\Inventory\Services\InventoryService;
use App\Modules\Parties\Models\Customer;
use App\Modules\Receivables\Models\Receivable;
use App\Modules\Sales\Models\Quote;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleItem;
use App\Modules\Sales\Models\SalePayment;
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
 * Confirmación de ventas (Fase 0 §2 "Una venta, una transacción").
 *
 * Documento, detalle, impuestos, pagos, inventario, caja, saldo por cobrar y
 * auditoría se confirman o se revierten juntos. El servidor recalcula
 * precios, impuestos, descuentos y límites: nunca confía en el navegador.
 * Idempotencia: la misma clave devuelve la misma venta; con datos distintos, 409.
 */
class SaleService
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly PermissionResolver $permissions,
        private readonly EntitlementService $entitlements,
        private readonly DocumentNumberer $numberer,
        private readonly InventoryService $inventory,
        private readonly MoneyLedger $ledger,
        private readonly CashService $cash,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param array{
     *     idempotency_key: string,
     *     customer?: string|null,
     *     lines: list<array{product: string, presentation?: string|null, quantity: string, discount?: string|null}>,
     *     payments?: list<array{method: string, amount: string, reference?: string|null}>,
     *     notes?: string|null,
     *     quote?: string|null,
     *     credit_override?: bool,
     * } $input
     */
    public function confirm(array $input): Sale
    {
        $this->entitlements->assertOperative();
        $key = $input['idempotency_key'];

        if (! preg_match('/^[0-9a-fA-F-]{36}$/', $key)) {
            throw new UserFacingException('Falta la clave de idempotencia de la venta.');
        }

        $hash = hash('sha256', (string) json_encode([$input['customer'] ?? null, $input['lines'], $input['payments'] ?? [], $input['quote'] ?? null]));

        if (($existing = $this->findByKey($key, $hash)) !== null) {
            return $existing;
        }

        $session = $this->cash->currentFor((int) Auth::id());

        if ($session === null) {
            throw new UserFacingException('Abre tu turno de caja antes de vender.', 409);
        }

        $company = $this->context->company();
        $customer = $this->resolveCustomer($input['customer'] ?? null);
        $lines = $this->priceLines($input['lines'], $company->prices_include_tax);
        $totals = $this->totals($lines);
        [$payments, $paid, $change, $credit] = $this->resolvePayments($input['payments'] ?? [], $totals['total']);

        if (! Dec::isZero($credit) && $customer === null) {
            throw new UserFacingException('Falta cobrar '.Dec::format($credit).'. Para vender al crédito selecciona un cliente con crédito.', 422);
        }

        $quote = ! empty($input['quote'])
            ? Quote::query()->where('ulid', $input['quote'])->where('status', Quote::OPEN)->first() ?? throw new UserFacingException('La cotización ya no está vigente.', 409)
            : null;

        try {
            return DB::transaction(function () use ($key, $hash, $session, $customer, $lines, $totals, $payments, $paid, $change, $credit, $quote, $input, $company): Sale {
                // Bloquea el turno: no puede cerrarse mientras se registra la venta.
                /** @var CashSession $lockedSession */
                $lockedSession = CashSession::query()->lockForUpdate()->findOrFail($session->id);

                if (! $lockedSession->isOpen()) {
                    throw new UserFacingException('El turno de caja se cerró. Abre uno nuevo para vender.', 409);
                }

                if (! Dec::isZero($credit)) {
                    // Con los saldos del cliente bloqueados: dos ventas simultáneas no superan el límite.
                    $this->assertCredit($customer, $credit, (bool) ($input['credit_override'] ?? false));
                }

                $sale = new Sale;
                $sale->forceFill([
                    'branch_id' => $lockedSession->branch_id,
                    'point_of_sale_id' => $lockedSession->point_of_sale_id,
                    'cash_session_id' => $lockedSession->id,
                    'number' => $this->numberer->next($lockedSession->branch_id, 'sale'),
                    'status' => Sale::COMPLETED,
                    'customer_id' => $customer?->id,
                    'customer_name' => $customer?->name,
                    'customer_document' => $customer?->displayDocument(),
                    'customer_nit' => $customer?->nit,
                    'customer_nrc' => $customer?->nrc,
                    'prices_include_tax' => $company->prices_include_tax,
                    'subtotal' => $totals['subtotal'],
                    'discount_total' => $totals['discount'],
                    'tax_total' => $totals['tax'],
                    'total' => $totals['total'],
                    'paid_total' => Dec::money(Dec::of($paid)->minus($change)),
                    'change_amount' => $change,
                    'credit_amount' => $credit,
                    'cost_total' => '0',
                    'idempotency_key' => $key,
                    'request_hash' => $hash,
                    'quote_id' => $quote?->id,
                    'notes' => $input['notes'] ?? null,
                    'user_id' => Auth::id(),
                    'business_date' => BusinessDate::today(),
                ])->save();

                // Inventario: sale al costo promedio vigente (Fase 0 §2).
                $movements = $this->inventory->apply(array_map(fn ($l) => [
                    'branch_id' => $sale->branch_id, 'product_id' => $l['product']->id, 'quantity' => '-'.$l['base_quantity'],
                    'type' => 'sale', 'reason' => 'Venta #'.$sale->displayNumber(),
                ], $lines), 'sale', $sale->id);

                $costTotal = BigDecimal::zero();
                foreach ($lines as $i => $line) {
                    $unitCost = $movements[$i]->unit_cost ?? '0';
                    $lineCost = Dec::of($line['base_quantity'])->multipliedBy($unitCost)->toScale(4, RoundingMode::HalfUp);
                    $costTotal = $costTotal->plus($lineCost);

                    $item = new SaleItem;
                    $item->forceFill([
                        'sale_id' => $sale->id,
                        'line_no' => $i + 1,
                        'product_id' => $line['product']->id,
                        'presentation_id' => $line['presentation']?->id,
                        'sku' => $line['product']->sku,
                        'name' => $line['presentation'] !== null ? $line['product']->name.' — '.$line['presentation']->name : $line['product']->name,
                        'unit_name' => $line['presentation']->name ?? $line['product']->unit->name,
                        'quantity' => $line['quantity'],
                        'base_quantity' => $line['base_quantity'],
                        'unit_price' => $line['unit_price'],
                        'discount' => $line['calc']['discount'],
                        'tax_id' => $line['tax_id'],
                        'tax_rate' => $line['tax_rate'],
                        'tax_treatment' => $line['product']->tax_treatment,
                        'base' => $line['calc']['base'],
                        'tax' => $line['calc']['tax'],
                        'total' => $line['calc']['total'],
                        'unit_cost' => Dec::cost($unitCost),
                        'cost_total' => (string) $lineCost,
                    ])->save();
                }

                $sale->forceFill(['cost_total' => (string) $costTotal])->save();

                // Pagos: el vuelto se descuenta del efectivo recibido.
                $remainingChange = Dec::of($change);
                foreach ($payments as $seq => $payment) {
                    $applied = Dec::of($payment['amount']);

                    if ($payment['method']->isCash() && $remainingChange->isPositive()) {
                        $deduct = $remainingChange->isGreaterThan($applied) ? $applied : $remainingChange;
                        $applied = $applied->minus($deduct);
                        $remainingChange = $remainingChange->minus($deduct);
                    }

                    $row = new SalePayment;
                    $row->forceFill([
                        'sale_id' => $sale->id, 'payment_method_id' => $payment['method']->id,
                        'amount' => $payment['amount'], 'reference' => $payment['reference'],
                    ])->save();

                    if ($applied->isPositive()) {
                        $this->ledger->record($sale->branch_id, $lockedSession->id, $payment['method'], 'in', 'sale', (string) $applied, 'sale', $sale->id, $seq + 1, 'Venta #'.$sale->displayNumber());
                    }
                }

                if (! Dec::isZero($credit) && $customer !== null) {
                    $receivable = new Receivable;
                    $receivable->forceFill([
                        'customer_id' => $customer->id,
                        'branch_id' => $sale->branch_id,
                        'sale_id' => $sale->id,
                        'original_amount' => $credit,
                        'balance' => $credit,
                        'issue_date' => $sale->business_date,
                        'due_date' => BusinessDate::now()->addDays(max(0, (int) $customer->credit_days))->toDateString(),
                        'status' => Receivable::OPEN,
                    ])->save();
                }

                if ($quote !== null) {
                    $quote->forceFill(['status' => Quote::CONVERTED, 'sale_id' => $sale->id])->save();
                }

                $this->audit->record('sale.confirmed', $sale, null, [
                    'number' => $sale->number, 'total' => $sale->total, 'credit' => $credit, 'lines' => count($lines),
                    'credit_override' => (bool) ($input['credit_override'] ?? false),
                ]);

                return $sale;
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            // Dos envíos simultáneos con la misma clave: gana el primero.
            return $this->findByKey($key, $hash) ?? throw $e;
        }
    }

    /**
     * Calcula líneas con precios del servidor (para el POS: vista previa sin confirmar).
     *
     * @param  list<array{product: string, presentation?: string|null, quantity: string, discount?: string|null}>  $rawLines
     * @return array{lines: list<array<string, mixed>>, totals: array{subtotal: string, discount: string, tax: string, total: string}}
     */
    public function preview(array $rawLines): array
    {
        $lines = $this->priceLines($rawLines, $this->context->company()->prices_include_tax);

        return [
            'lines' => array_map(fn ($l) => [
                'product' => $l['product']->ulid, 'name' => $l['product']->name, 'quantity' => $l['quantity'],
                'unit_price' => $l['unit_price'], 'discount' => $l['calc']['discount'], 'tax' => $l['calc']['tax'], 'total' => $l['calc']['total'],
            ], $lines),
            'totals' => $this->totals($lines),
        ];
    }

    /**
     * @param  list<array{product: string, presentation?: string|null, quantity: string, discount?: string|null}>  $rawLines
     * @return list<array{product: Product, presentation: Presentation|null, quantity: string, base_quantity: string, unit_price: string, tax_id: int|null, tax_rate: string, calc: array{gross: string, discount: string, base: string, tax: string, total: string}}>
     */
    public function priceLines(array $rawLines, bool $taxIncluded): array
    {
        if ($rawLines === [] || count($rawLines) > 300) {
            throw new UserFacingException('La venta debe tener entre 1 y 300 líneas.');
        }

        $products = Product::query()->with(['unit', 'tax'])->whereIn('ulid', array_column($rawLines, 'product'))->get()->keyBy('ulid');
        $presentationIds = array_values(array_filter(array_column($rawLines, 'presentation')));
        $presentations = Presentation::query()->whereIn('ulid', $presentationIds)->get()->keyBy('ulid');
        $canDiscount = $this->permissions->allows('sales.discount');
        $lines = [];

        foreach ($rawLines as $raw) {
            $product = $products->get($raw['product']);

            if ($product === null || ! $product->isActive()) {
                throw new UserFacingException('Hay productos que no existen o están archivados.');
            }

            $presentation = null;
            if (! empty($raw['presentation'])) {
                $presentation = $presentations->get($raw['presentation']);

                if ($presentation === null || $presentation->product_id !== $product->id || $presentation->status !== 'active') {
                    throw new UserFacingException("La presentación de «{$product->name}» no es válida.");
                }
            }

            $qty = Dec::parse($raw['quantity'], Dec::QTY);

            if ($qty === null || Dec::of($qty)->isNegativeOrZero()) {
                throw new UserFacingException("La cantidad de «{$product->name}» debe ser mayor que cero.");
            }

            $baseQty = $presentation !== null ? Dec::qty(Dec::of($qty)->multipliedBy((string) $presentation->factor)) : $qty;

            if (! $product->unit->allows_decimals && ! Dec::of($baseQty)->isEqualTo(Dec::of($baseQty)->toScale(0, RoundingMode::Down))) {
                throw new UserFacingException("«{$product->name}» se vende en unidades enteras.");
            }

            $discount = Dec::parse($raw['discount'] ?? '0', Dec::MONEY) ?? throw new UserFacingException('Descuento no válido.');

            if (! Dec::isZero($discount) && (! $canDiscount || ! $product->allow_discount)) {
                throw new UserFacingException("No está permitido aplicar descuento a «{$product->name}».", 403);
            }

            $unitPrice = (string) ($presentation->price ?? $product->price);
            $rate = $product->effectiveTaxRate();

            try {
                $calc = LineCalculator::compute($qty, $unitPrice, $discount, $rate, $taxIncluded);
            } catch (\InvalidArgumentException $e) {
                throw new UserFacingException("«{$product->name}»: ".$e->getMessage());
            }

            $lines[] = [
                'product' => $product, 'presentation' => $presentation, 'quantity' => $qty, 'base_quantity' => $baseQty,
                'unit_price' => Dec::price($unitPrice), 'tax_id' => $product->tax_treatment === Product::TAXED ? $product->tax_id : null,
                'tax_rate' => Dec::round($rate, Dec::RATE), 'calc' => $calc,
            ];
        }

        return $lines;
    }

    /**
     * @param  list<array{calc: array{gross: string, discount: string, base: string, tax: string, total: string}}>  $lines
     * @return array{subtotal: string, discount: string, tax: string, total: string}
     */
    private function totals(array $lines): array
    {
        return [
            'subtotal' => Dec::money(Dec::sum(array_map(fn ($l) => $l['calc']['base'], $lines))),
            'discount' => Dec::money(Dec::sum(array_map(fn ($l) => $l['calc']['discount'], $lines))),
            'tax' => Dec::money(Dec::sum(array_map(fn ($l) => $l['calc']['tax'], $lines))),
            'total' => Dec::money(Dec::sum(array_map(fn ($l) => $l['calc']['total'], $lines))),
        ];
    }

    /**
     * @param  list<array{method: string, amount: string, reference?: string|null}>  $raw
     * @return array{0: list<array{method: PaymentMethod, amount: string, reference: string|null}>, 1: string, 2: string, 3: string}
     */
    private function resolvePayments(array $raw, string $total): array
    {
        if (count($raw) > 10) {
            throw new UserFacingException('Demasiados pagos en una venta.');
        }

        $methods = PaymentMethod::query()->where('is_active', true)->whereIn('ulid', array_column($raw, 'method'))->get()->keyBy('ulid');
        $payments = [];
        $paid = BigDecimal::zero();
        $cash = BigDecimal::zero();

        foreach ($raw as $p) {
            $method = $methods->get($p['method']) ?? throw new UserFacingException('Método de pago no válido.');
            $amount = Dec::parse($p['amount'], Dec::MONEY);

            if ($amount === null || Dec::of($amount)->isNegativeOrZero()) {
                throw new UserFacingException('Los importes de pago deben ser mayores que cero.');
            }

            $reference = isset($p['reference']) && trim((string) $p['reference']) !== '' ? mb_substr(trim((string) $p['reference']), 0, 60) : null;

            if ($method->requires_reference && $reference === null) {
                throw new UserFacingException("Indica la referencia del pago con {$method->name}.");
            }

            $payments[] = ['method' => $method, 'amount' => $amount, 'reference' => $reference];
            $paid = $paid->plus($amount);
            $cash = $method->isCash() ? $cash->plus($amount) : $cash;
        }

        $nonCash = $paid->minus($cash);

        if ($nonCash->isGreaterThan($total)) {
            throw new UserFacingException('Los pagos con tarjeta o transferencia no pueden superar el total.');
        }

        $change = $paid->isGreaterThan($total) ? $paid->minus($total) : BigDecimal::zero();
        $credit = $paid->isLessThan($total) ? Dec::of($total)->minus($paid) : BigDecimal::zero();

        return [$payments, Dec::money($paid), Dec::money($change), Dec::money($credit)];
    }

    private function assertCredit(?Customer $customer, string $credit, bool $override): void
    {
        if ($customer === null) {
            throw new UserFacingException('Falta cobrar '.Dec::format($credit).'. Para vender al crédito selecciona un cliente con crédito.', 422);
        }

        if (! $this->permissions->allows('sales.credit')) {
            throw new UserFacingException('No tienes permiso para vender al crédito.', 403);
        }

        if (! $customer->credit_enabled) {
            throw new UserFacingException("«{$customer->name}» no tiene crédito habilitado.", 422);
        }

        $open = (string) DB::table('receivables')->where('company_id', $customer->company_id)
            ->where('customer_id', $customer->id)->where('status', 'open')->lockForUpdate()->sum('balance');
        $after = Dec::of($open)->plus($credit);

        if ($after->isGreaterThan((string) $customer->credit_limit)) {
            if (! $override || ! $this->permissions->allows('sales.credit.override')) {
                throw new UserFacingException(sprintf(
                    'La venta excede el límite de crédito de «%s»: límite %s, saldo actual %s, esta venta %s.',
                    $customer->name, Dec::format((string) $customer->credit_limit), Dec::format($open), Dec::format($credit),
                ), 422);
            }
        }
    }

    private function resolveCustomer(?string $ulid): ?Customer
    {
        if ($ulid === null || $ulid === '') {
            return null;
        }

        $customer = Customer::query()->where('ulid', $ulid)->first();

        if ($customer === null || ! $customer->isActive()) {
            throw new UserFacingException('Cliente no válido.', 422);
        }

        return $customer;
    }

    private function findByKey(string $key, string $hash): ?Sale
    {
        $sale = Sale::query()->where('idempotency_key', $key)->first();

        if ($sale !== null && $sale->request_hash !== $hash) {
            throw new UserFacingException("La venta #{$sale->displayNumber()} de esta pantalla ya quedó registrada. Revísala en Ventas y recarga el punto de venta antes de continuar.", 409);
        }

        return $sale;
    }
}
