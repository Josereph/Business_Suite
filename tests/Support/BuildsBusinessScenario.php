<?php

namespace Tests\Support;

use App\Core\Authorization\Models\Role;
use App\Core\Tenancy\CompanyContext;
use App\Core\Tenancy\Models\Company;
use App\Core\Tenancy\Models\Membership;
use App\Models\User;
use App\Modules\Branches\Models\Branch;
use App\Modules\Branches\Models\PointOfSale;
use App\Modules\Branches\Services\BranchService;
use App\Modules\Catalog\Models\Tax;
use App\Modules\Catalog\Services\CatalogSetupService;
use App\Modules\Catalog\Services\ProductService;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Services\ExpenseService;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Services\StockOperationsService;
use App\Modules\Parties\Services\PartyService;
use App\Modules\Purchasing\Services\PurchaseService;
use App\Modules\Receivables\Services\CollectionService;
use App\Modules\Sales\Models\HeldSale;
use App\Modules\Sales\Services\QuoteService;
use App\Modules\Sales\Services\SaleService;
use App\Modules\Users\Services\InvitationService;
use Illuminate\Support\Str;

/**
 * Crea, por los servicios reales, un registro de cada tipo que aparece en
 * una ruta de empresa. Deja el contexto limpio, como al inicio de una solicitud.
 */
trait BuildsBusinessScenario
{
    use InteractsWithTenancy;

    /** @return array<string, string|int> parámetro de ruta => valor */
    protected function buildScenario(User $owner, Company $company): array
    {
        $this->useCompany($owner, $company);
        $main = Branch::query()->where('code', '0001')->firstOrFail();
        $north = app(BranchService::class)->create(['code' => '0002', 'name' => 'Norte']);
        $product = $this->makeProduct('ESC-1', '11.30', ['min_stock' => '500']);
        $presentation = app(ProductService::class)->savePresentation($product, ['name' => 'Caja x 2', 'factor' => '2', 'barcode' => '750'.$company->id, 'price' => '20.00']);
        $category = app(CatalogSetupService::class)->save('category', ['name' => 'General']);
        $this->stockIn($product, '100', '5');
        $session = $this->openCash('500.00');
        $parties = app(PartyService::class);
        $customer = $parties->saveCustomer(['kind' => 'person', 'name' => 'Cliente Uno', 'credit_enabled' => true, 'credit_limit' => '1000', 'credit_days' => 10], null, true);
        $supplier = $parties->saveSupplier(['name' => 'Proveedor Uno', 'payment_terms_days' => 15]);
        $parties->addNote($customer, 'Llamar el lunes');
        $ops = app(StockOperationsService::class);
        $transfer = $ops->dispatchTransfer($main, $north, [['product_id' => $product->id, 'quantity' => '3']], null);
        $count = $ops->openCount($main, [$product->id], null);
        $sale = app(SaleService::class)->confirm(['idempotency_key' => (string) Str::uuid(), 'customer' => $customer->ulid, 'lines' => [['product' => $product->ulid, 'quantity' => '2']], 'payments' => []]);
        $quote = app(QuoteService::class)->save(null, $customer, null, '2099-01-01', [['product' => $product->ulid, 'quantity' => '1']], null);
        $held = HeldSale::query()->create(['branch_id' => $main->id, 'user_id' => $owner->id, 'label' => 'Espera', 'payload' => ['lines' => [], 'cart' => []]]);
        $purchases = app(PurchaseService::class);
        $order = $purchases->createOrder($main, $supplier, [['product_id' => $product->id, 'quantity' => '10', 'unit_cost' => '4']], null, null);
        $purchase = $purchases->receive($main, $supplier, ['condition' => 'credit', 'idempotency_key' => (string) Str::uuid()], [['product_id' => $product->id, 'quantity' => '5', 'unit_cost' => '4']]);
        $payment = app(CollectionService::class)->collect($customer, $this->method('EFECTIVO'), '5.00', [], null, null, (string) Str::uuid());
        $expense = app(ExpenseService::class)->register(ExpenseCategory::query()->firstOrFail(), $this->method('EFECTIVO'), '3.00', 'Agua', null, null, (string) Str::uuid());
        $role = Role::query()->where('template_code', 'seller')->firstOrFail();
        $invitation = app(InvitationService::class)->invite('nuevo'.$company->id.'@example.test', $role, true, []);
        $this->addMember($company, 'cashier');
        $member = Membership::query()->where('user_id', '!=', $owner->id)->firstOrFail();

        $map = [
            'branch' => $main->ulid, 'pointOfSale' => PointOfSale::query()->firstOrFail()->ulid, 'member' => $member->ulid,
            'invitation' => $invitation->ulid, 'role' => $role->ulid, 'product' => $product->ulid, 'presentation' => $presentation->ulid,
            'ulid' => (string) $category->getAttribute('ulid'), 'tax' => Tax::query()->firstOrFail()->ulid, 'customer' => $customer->ulid,
            'supplier' => $supplier->ulid, 'adjustment' => StockAdjustment::query()->firstOrFail()->ulid, 'transfer' => $transfer->ulid,
            'count' => $count->ulid, 'session' => $session->ulid, 'method' => $this->method('TARJETA')->ulid, 'held' => $held->ulid,
            'sale' => $sale->ulid, 'quote' => $quote->ulid, 'order' => $order->ulid, 'purchase' => $purchase->ulid,
            'payment' => $payment->ulid, 'expense' => $expense->ulid,
        ];
        app(CompanyContext::class)->clear();

        return $map;
    }
}
