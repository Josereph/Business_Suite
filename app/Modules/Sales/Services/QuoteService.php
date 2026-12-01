<?php

namespace App\Modules\Sales\Services;

use App\Core\Audit\AuditLogger;
use App\Core\Documents\DocumentNumberer;
use App\Core\Money\Dec;
use App\Core\Support\BusinessDate;
use App\Core\Support\UserFacingException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Parties\Models\Customer;
use App\Modules\Sales\Models\Quote;
use App\Modules\Sales\Models\QuoteItem;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Cotizaciones. Usan el mismo cálculo de precios e impuestos que la venta;
 * no afectan inventario, caja ni saldos. Se convierten en venta desde el POS.
 */
class QuoteService
{
    public function __construct(
        private readonly SaleService $sales,
        private readonly CompanyContext $context,
        private readonly DocumentNumberer $numberer,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  list<array{product: string, presentation?: string|null, quantity: string, discount?: string|null}>  $lines
     */
    public function save(?Quote $quote, ?Customer $customer, ?string $customerName, string $validUntil, array $lines, ?string $notes): Quote
    {
        if ($quote !== null && $quote->status !== Quote::OPEN) {
            throw new UserFacingException('Solo se editan cotizaciones vigentes.');
        }

        if ($validUntil < BusinessDate::today()) {
            throw new UserFacingException('La fecha de vencimiento no puede ser anterior a hoy.');
        }

        $branchId = $quote->branch_id ?? $this->context->currentBranchId() ?? throw new UserFacingException('Selecciona una sucursal de trabajo.');
        $taxIncluded = $this->context->company()->prices_include_tax;
        $priced = $this->sales->priceLines($lines, $taxIncluded);

        return DB::transaction(function () use ($quote, $customer, $customerName, $validUntil, $priced, $notes, $branchId, $taxIncluded): Quote {
            $isNew = $quote === null;
            $quote ??= new Quote;

            $quote->forceFill([
                'branch_id' => $branchId,
                'number' => $quote->number ?? $this->numberer->next($branchId, 'quote'),
                'status' => Quote::OPEN,
                'customer_id' => $customer?->id,
                'customer_name' => $customer->name ?? ($customerName !== null && trim($customerName) !== '' ? trim($customerName) : null),
                'valid_until' => $validUntil,
                'prices_include_tax' => $taxIncluded,
                'subtotal' => Dec::money(Dec::sum(array_map(fn ($l) => $l['calc']['base'], $priced))),
                'discount_total' => Dec::money(Dec::sum(array_map(fn ($l) => $l['calc']['discount'], $priced))),
                'tax_total' => Dec::money(Dec::sum(array_map(fn ($l) => $l['calc']['tax'], $priced))),
                'total' => Dec::money(Dec::sum(array_map(fn ($l) => $l['calc']['total'], $priced))),
                'notes' => $notes,
                'user_id' => $quote->user_id ?? Auth::id(),
            ])->save();

            QuoteItem::query()->where('quote_id', $quote->id)->delete();

            foreach ($priced as $i => $line) {
                $item = new QuoteItem;
                $item->forceFill([
                    'quote_id' => $quote->id, 'line_no' => $i + 1, 'product_id' => $line['product']->id,
                    'name' => $line['product']->name, 'quantity' => $line['base_quantity'], 'unit_price' => Dec::price((string) $line['product']->price),
                    'discount' => $line['calc']['discount'], 'tax_rate' => $line['tax_rate'], 'tax_treatment' => $line['product']->tax_treatment,
                    'base' => $line['calc']['base'], 'tax' => $line['calc']['tax'], 'total' => $line['calc']['total'],
                ])->save();
            }

            $this->audit->record($isNew ? 'quote.created' : 'quote.updated', $quote, null, ['total' => $quote->total]);

            return $quote;
        });
    }

    public function cancel(Quote $quote): void
    {
        if ($quote->status !== Quote::OPEN) {
            throw new UserFacingException('Solo se cancelan cotizaciones vigentes.');
        }

        DB::transaction(function () use ($quote): void {
            $quote->forceFill(['status' => Quote::CANCELLED])->save();
            $this->audit->record('quote.cancelled', $quote);
        });
    }
}
