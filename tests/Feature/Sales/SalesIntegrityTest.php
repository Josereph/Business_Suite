<?php

namespace Tests\Feature\Sales;

use App\Core\Money\Dec;
use App\Core\Support\UserFacingException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Branches\Models\Branch;
use App\Modules\Branches\Services\BranchService;
use App\Modules\Catalog\Models\Product;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Services\ExpenseService;
use App\Modules\Inventory\Exceptions\InsufficientStock;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Services\PartyService;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Services\PurchaseService;
use App\Modules\Receivables\Services\CollectionService;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Services\SaleCorrectionService;
use App\Modules\Sales\Services\SaleService;
use App\Modules\Treasury\Services\CashService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\InteractsWithTenancy;
use Tests\TestCase;

/**
 * Una venta cuadra en inventario, pagos, caja y cuentas por cobrar; un fallo
 * no deja registros parciales; devoluciones, anulaciones, compras parciales,
 * cobros y gastos son coherentes. Importes esperados calculados a mano.
 */
class SalesIntegrityTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Product $cement;

    private Product $nails;

    protected function setUp(): void
    {
        parent::setUp();
        [$owner, $company] = $this->createCompany();
        $this->useCompany($owner, $company);

        // IVA incluido (configuración por defecto de la empresa).
        $this->cement = $this->makeProduct('CEM', '11.30');           // 10.00 + IVA 1.30
        $this->nails = $this->makeProduct('CLA', '0.50', ['unit' => 'LB']); // fraccionable
        $this->stockIn($this->cement, '20', '7.00');
        $this->stockIn($this->nails, '50', '0.20');
        $this->openCash('50.00');
    }

    /**
     * @param  list<array<string, string>>  $lines
     * @param  list<array<string, string>>  $payments
     * @param  array<string, mixed>  $overrides
     */
    private function sell(array $lines, array $payments, array $overrides = []): Sale
    {
        return app(SaleService::class)->confirm($overrides + [
            'idempotency_key' => (string) Str::uuid(),
            'lines' => $lines,
            'payments' => $payments,
        ]);
    }

    /** @return array<string, string> */
    private function cashPay(string $amount): array
    {
        return ['method' => $this->method('EFECTIVO')->ulid, 'amount' => $amount];
    }

    public function test_a_cash_sale_balances_inventory_cash_and_cost(): void
    {
        // 2 × 11.30 + 2.5 lb × 0.50 = 22.60 + 1.25 = 23.85. Paga 30.00 → vuelto 6.15.
        $sale = $this->sell([
            ['product' => $this->cement->ulid, 'quantity' => '2'],
            ['product' => $this->nails->ulid, 'quantity' => '2.5'],
        ], [$this->cashPay('30.00')]);

        $this->assertSame('23.85', $sale->total);
        // Bases: 22.60/1.13 = 20.00; 1.25/1.13 = 1.106… → 1.11. IVA: 2.60 + 0.14 = 2.74.
        $this->assertSame('21.11', $sale->subtotal);
        $this->assertSame('2.74', $sale->tax_total);
        $this->assertSame('6.15', $sale->change_amount);
        $this->assertSame('23.85', $sale->paid_total);
        // Costo: 2 × 7.00 + 2.5 × 0.20 = 14.50
        $this->assertSame('14.5000', $sale->cost_total);

        $this->assertSame('18.0000', $this->stockOf($this->cement));
        $this->assertSame('47.5000', $this->stockOf($this->nails));
        $this->assertSame(['23.85'], DB::table('financial_movements')->where('source_type', 'sale')->pluck('amount')->all());

        // Efectivo esperado = 50.00 de fondo + 23.85 = 73.85
        $cash = app(CashService::class);
        $this->assertSame('73.85', $cash->expectedCash($cash->currentFor((int) auth()->id()) ?? $this->fail('sin turno')));
        $this->assertSame(1, $sale->number);
    }

    public function test_cr2_a_failing_line_rolls_back_the_whole_sale(): void
    {
        try {
            $this->sell([
                ['product' => $this->nails->ulid, 'quantity' => '1'],
                ['product' => $this->cement->ulid, 'quantity' => '21'], // solo hay 20
            ], [$this->cashPay('300.00')]);
            $this->fail('Se esperaba InsufficientStock');
        } catch (InsufficientStock) {
        }

        $this->assertSame(0, Sale::query()->count());
        $this->assertSame(0, DB::table('sale_items')->count());
        $this->assertSame(0, DB::table('financial_movements')->count());
        $this->assertSame('50.0000', $this->stockOf($this->nails), 'La línea válida tampoco debe descontarse');
        $this->assertSame(0, DB::table('stock_movements')->where('type', 'sale')->count());

        // El número no se consume: la siguiente venta es la 1.
        $this->assertSame(1, $this->sell([['product' => $this->nails->ulid, 'quantity' => '1']], [$this->cashPay('0.50')])->number);
    }

    public function test_cr3_duplicate_requests_do_not_duplicate_the_sale_or_the_payment(): void
    {
        $key = (string) Str::uuid();
        $payload = [['product' => $this->cement->ulid, 'quantity' => '1']];

        $first = $this->sell($payload, [$this->cashPay('11.30')], ['idempotency_key' => $key]);
        $second = $this->sell($payload, [$this->cashPay('11.30')], ['idempotency_key' => $key]);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Sale::query()->count());
        $this->assertSame(1, DB::table('financial_movements')->count());
        $this->assertSame('19.0000', $this->stockOf($this->cement));

        // Misma clave con datos distintos: rechazada.
        $this->expectException(UserFacingException::class);
        $this->sell([['product' => $this->cement->ulid, 'quantity' => '5']], [$this->cashPay('56.50')], ['idempotency_key' => $key]);
    }

    public function test_server_ignores_client_prices_and_rejects_unauthorized_discounts(): void
    {
        // El navegador no puede enviar precio: se usa el del catálogo.
        $sale = $this->sell([['product' => $this->cement->ulid, 'quantity' => '1', 'price' => '0.01']], [$this->cashPay('11.30')]);
        $this->assertSame('11.30', $sale->total);

        // Un cajero sin sales.discount no puede descontar.
        [, $company] = [null, app(CompanyContext::class)->company()];
        $cashier = $this->addMember($company, 'cashier');
        $pos2 = app(BranchService::class)->createPointOfSale(Branch::query()->where('code', '0001')->firstOrFail(), ['code' => '0002', 'name' => 'Caja 2']);
        $this->useCompany($cashier, $company);
        app(CashService::class)->open($pos2, '0'); // una caja solo admite un turno abierto: el cajero usa la caja 2

        $this->expectException(UserFacingException::class);
        $this->sell([['product' => $this->cement->ulid, 'quantity' => '1', 'discount' => '1.00']], [$this->cashPay('10.30')]);
    }

    public function test_credit_sales_respect_the_limit_and_create_receivables(): void
    {
        $customer = app(PartyService::class)->saveCustomer([
            'kind' => 'person', 'name' => 'Ferretería El Clavo', 'credit_enabled' => true, 'credit_limit' => '50.00', 'credit_days' => 15,
        ], null, true);

        // 4 × 11.30 = 45.20; paga 5.20 con tarjeta → 40.00 al crédito.
        $sale = $this->sell([['product' => $this->cement->ulid, 'quantity' => '4']], [
            ['method' => $this->method('TARJETA')->ulid, 'amount' => '5.20', 'reference' => 'AUT-123'],
        ], ['customer' => $customer->ulid]);

        $this->assertSame('40.00', $sale->credit_amount);
        $this->assertSame('40.00', DB::table('receivables')->where('sale_id', $sale->id)->value('balance'));

        // Otra venta de 11.30 al crédito excede el límite: 40 + 11.30 > 50. Nada se registra.
        try {
            $this->sell([['product' => $this->cement->ulid, 'quantity' => '1']], [], ['customer' => $customer->ulid]);
            $this->fail('Se esperaba rechazo por límite de crédito');
        } catch (UserFacingException $e) {
            $this->assertStringContainsString('límite de crédito', $e->getMessage());
        }

        $this->assertSame(1, Sale::query()->count());
        $this->assertSame('16.0000', $this->stockOf($this->cement));
    }

    public function test_collections_apply_to_oldest_balances_and_keep_advances(): void
    {
        $customer = app(PartyService::class)->saveCustomer(['kind' => 'person', 'name' => 'Cliente Crédito', 'credit_enabled' => true, 'credit_limit' => '500', 'credit_days' => 30], null, true);
        $a = $this->sell([['product' => $this->cement->ulid, 'quantity' => '1']], [], ['customer' => $customer->ulid]); // 11.30
        $b = $this->sell([['product' => $this->cement->ulid, 'quantity' => '2']], [], ['customer' => $customer->ulid]); // 22.60

        // Abono de 40.00: liquida 11.30, liquida 22.60 y quedan 6.10 de anticipo.
        $payment = app(CollectionService::class)->collect($customer, $this->method('EFECTIVO'), '40.00', [], null, null, (string) Str::uuid());

        $this->assertSame('6.10', $payment->unapplied_amount);
        $this->assertSame(['0.00', '0.00'], DB::table('receivables')->whereIn('sale_id', [$a->id, $b->id])->orderBy('id')->pluck('balance')->all());
        $this->assertSame(['paid', 'paid'], DB::table('receivables')->orderBy('id')->pluck('status')->all());
        $this->assertSame('40.00', DB::table('financial_movements')->where('kind', 'collection')->value('amount'));
    }

    public function test_cr6_returns_never_exceed_what_was_sold_and_partials_add_up_exactly(): void
    {
        // 3 × 11.30 = 33.90
        $sale = $this->sell([['product' => $this->cement->ulid, 'quantity' => '3']], [$this->cashPay('33.90')]);
        $item = $sale->items()->firstOrFail();
        $returns = app(SaleCorrectionService::class);

        $r1 = $returns->returnItems($sale, [['sale_item_id' => $item->id, 'quantity' => '1', 'condition' => 'good']], 'cash', 'No era la medida', (string) Str::uuid());
        $r2 = $returns->returnItems($sale, [['sale_item_id' => $item->id, 'quantity' => '2', 'condition' => 'damaged']], 'cash', 'Sacos rotos', (string) Str::uuid());

        $this->assertSame('33.90', Dec::money(Dec::of((string) $r1->total)->plus((string) $r2->total)));

        // Buen estado reingresa; dañado reingresa y sale como merma: 20 − 3 + 1 = 18.
        $this->assertSame('18.0000', $this->stockOf($this->cement));
        $this->assertSame(1, DB::table('stock_movements')->where('type', 'waste')->count());

        try {
            $returns->returnItems($sale, [['sale_item_id' => $item->id, 'quantity' => '1', 'condition' => 'good']], 'cash', 'Otra más', (string) Str::uuid());
            $this->fail('Se esperaba rechazo (CR6)');
        } catch (UserFacingException $e) {
            $this->assertSame(422, $e->status());
        }

        $this->assertSame('3.0000', $item->fresh()?->returned_quantity);
        // Efectivo esperado: 50 + 33.90 − 33.90 = 50.00
        $cash = app(CashService::class);
        $this->assertSame('50.00', $cash->expectedCash($cash->currentFor((int) auth()->id()) ?? $this->fail('sin turno')));
    }

    public function test_returning_a_credit_sale_never_refunds_money_that_was_not_paid(): void
    {
        $customer = app(PartyService::class)->saveCustomer(['kind' => 'person', 'name' => 'Crédito', 'credit_enabled' => true, 'credit_limit' => '100', 'credit_days' => 0], null, true);
        // 22.60: paga 5.00 y debe 17.60.
        $sale = $this->sell([['product' => $this->cement->ulid, 'quantity' => '2']], [$this->cashPay('5.00')], ['customer' => $customer->ulid]);
        $item = $sale->items()->firstOrFail();

        $return = app(SaleCorrectionService::class)->returnItems($sale, [['sale_item_id' => $item->id, 'quantity' => '2', 'condition' => 'good']], 'cash', 'Se arrepintió', (string) Str::uuid());

        $this->assertSame('17.60', $return->credited_amount);
        $this->assertSame('5.00', $return->refunded_amount);
        $this->assertSame('0.00', DB::table('receivables')->where('sale_id', $sale->id)->value('balance'));
        $cash = app(CashService::class);
        $this->assertSame('50.00', $cash->expectedCash($cash->currentFor((int) auth()->id()) ?? $this->fail('sin turno')));
    }

    public function test_voiding_a_sale_compensates_stock_money_and_receivable(): void
    {
        $customer = app(PartyService::class)->saveCustomer(['kind' => 'person', 'name' => 'Cliente', 'credit_enabled' => true, 'credit_limit' => '100', 'credit_days' => 0], null, true);
        $sale = $this->sell([['product' => $this->cement->ulid, 'quantity' => '2']], [$this->cashPay('10.00')], ['customer' => $customer->ulid]);

        app(SaleCorrectionService::class)->void($sale, 'Error de digitación');

        $this->assertSame('voided', $sale->fresh()?->status);
        $this->assertSame('20.0000', $this->stockOf($this->cement));
        $this->assertSame('cancelled', DB::table('receivables')->where('sale_id', $sale->id)->value('status'));
        $this->assertSame(['in' => '10.00', 'out' => '10.00'], DB::table('financial_movements')->where('source_type', 'sale')->pluck('amount', 'direction')->all());
        // Los registros originales siguen ahí: se compensan, no se borran.
        $this->assertSame(1, DB::table('sale_items')->where('sale_id', $sale->id)->count());
    }

    public function test_cash_closing_requires_explanation_for_differences(): void
    {
        $this->sell([['product' => $this->cement->ulid, 'quantity' => '1']], [$this->cashPay('20.00')]); // entra 11.30
        $cash = app(CashService::class);
        $session = $cash->currentFor((int) auth()->id()) ?? $this->fail('sin turno');
        $cash->cashMovement($session, 'out', '10.00', 'Depósito al banco');

        // Esperado: 50.00 + 11.30 − 10.00 = 51.30
        try {
            $cash->close($session, '51.00', null);
            $this->fail('Se esperaba exigir justificación');
        } catch (UserFacingException) {
        }

        $closed = $cash->close($session, '51.00', 'Faltaron 30 centavos de cambio');
        $this->assertSame('51.30', $closed->expected_cash);
        $this->assertSame('-0.30', $closed->difference);
        $this->assertNull($closed->open_marker);

        // Sin turno abierto no se puede vender.
        $this->expectException(UserFacingException::class);
        $this->sell([['product' => $this->cement->ulid, 'quantity' => '1']], [$this->cashPay('11.30')]);
    }

    public function test_cr7_partial_receipts_update_the_order_and_never_exceed_it(): void
    {
        $supplier = app(PartyService::class)->saveSupplier(['name' => 'Distribuidora Norte']);
        $branch = Branch::query()->where('code', '0001')->firstOrFail();
        $purchases = app(PurchaseService::class);
        $order = $purchases->createOrder($branch, $supplier, [['product_id' => $this->nails->id, 'quantity' => '100', 'unit_cost' => '0.18']], null, null);
        $line = $order->lines()->firstOrFail();

        $purchases->receive($branch, $supplier, ['condition' => 'credit', 'purchase_order' => $order, 'idempotency_key' => (string) Str::uuid()], [
            ['product_id' => $this->nails->id, 'quantity' => '60', 'unit_cost' => '0.18', 'purchase_order_line_id' => $line->id],
        ]);
        $this->assertSame(PurchaseOrder::PARTIAL, $order->refresh()->status);
        $this->assertSame('110.0000', $this->stockOf($this->nails));

        try {
            $purchases->receive($branch, $supplier, ['condition' => 'credit', 'purchase_order' => $order, 'idempotency_key' => (string) Str::uuid()], [
                ['product_id' => $this->nails->id, 'quantity' => '41', 'unit_cost' => '0.18', 'purchase_order_line_id' => $line->id],
            ]);
            $this->fail('Se esperaba rechazo por exceder lo ordenado');
        } catch (UserFacingException) {
        }

        $purchases->receive($branch, $supplier, ['condition' => 'credit', 'purchase_order' => $order, 'idempotency_key' => (string) Str::uuid()], [
            ['product_id' => $this->nails->id, 'quantity' => '40', 'unit_cost' => '0.18', 'purchase_order_line_id' => $line->id],
        ]);
        $this->assertSame(PurchaseOrder::RECEIVED, $order->refresh()->status);
        $this->assertSame('150.0000', $this->stockOf($this->nails));
    }

    public function test_supplier_returns_reduce_the_payable_and_revalue_cost(): void
    {
        $supplier = app(PartyService::class)->saveSupplier(['name' => 'Proveedor X', 'payment_terms_days' => 30]);
        $branch = Branch::query()->where('code', '0001')->firstOrFail();
        $product = $this->makeProduct('PRV', '5.00', ['tax_treatment' => 'exempt']);
        $purchases = app(PurchaseService::class);

        $this->stockIn($product, '10', '2.00');
        $purchase = $purchases->receive($branch, $supplier, ['condition' => 'credit', 'idempotency_key' => (string) Str::uuid()], [
            ['product_id' => $product->id, 'quantity' => '10', 'unit_cost' => '4.00'],
        ]);
        // Promedio: (10 × 2 + 10 × 4) / 20 = 3.00
        $line = $purchase->lines()->firstOrFail();
        $purchases->returnToSupplier($purchase, [$line->id => '5'], 'Producto defectuoso');

        // Valor restante: 20 × 3 − 5 × 4 = 40 / 15 = 2.666667
        $this->assertSame('15.0000', $this->stockOf($product));
        $this->assertSame('2.666667', DB::table('stock_balances')->where('product_id', $product->id)->value('avg_cost'));
        // Cuenta por pagar: 40.00 (exento) − 20.00 = 20.00
        $this->assertSame('20.00', DB::table('payables')->where('purchase_id', $purchase->id)->value('balance'));
    }

    public function test_cash_expenses_create_exactly_one_money_movement_and_voids_compensate(): void
    {
        $service = app(ExpenseService::class);
        $category = ExpenseCategory::query()->where('name', 'Agua')->firstOrFail();
        $key = (string) Str::uuid();

        $expense = $service->register($category, $this->method('EFECTIVO'), '15.75', 'Recibo de agua', 'A-1', null, $key);
        $again = $service->register($category, $this->method('EFECTIVO'), '15.75', 'Recibo de agua', 'A-1', null, $key);

        $this->assertSame($expense->id, $again->id);
        $this->assertSame(1, DB::table('financial_movements')->where('source_type', 'expense')->count());

        $cash = app(CashService::class);
        $session = $cash->currentFor((int) auth()->id()) ?? $this->fail('sin turno');
        $this->assertSame('34.25', $cash->expectedCash($session)); // 50 − 15.75

        $service->void($expense, 'Se pagó dos veces por error');
        $this->assertSame('50.00', $cash->expectedCash($session));

        // No se puede gastar más efectivo del que hay.
        $this->expectException(UserFacingException::class);
        $service->register($category, $this->method('EFECTIVO'), '50.01', 'Excesivo', null, null, (string) Str::uuid());
    }

    public function test_customers_need_credit_permission_to_get_credit(): void
    {
        $this->expectException(UserFacingException::class);
        app(PartyService::class)->saveCustomer(['kind' => 'person', 'name' => 'X', 'credit_enabled' => true, 'credit_limit' => '100'], null, false);
        $this->assertSame(0, Customer::query()->count());
    }
}
