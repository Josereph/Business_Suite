<?php

namespace Tests\Support;

use App\Core\Authorization\Models\Role;
use App\Core\Authorization\PermissionResolver;
use App\Core\Entitlements\EntitlementService;
use App\Core\Tenancy\CompanyContext;
use App\Core\Tenancy\Middleware\ResolveCompanyContext;
use App\Core\Tenancy\Models\Company;
use App\Core\Tenancy\Models\Membership;
use App\Models\User;
use App\Modules\Branches\Models\Branch;
use App\Modules\Branches\Models\PointOfSale;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Tax;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Catalog\Services\ProductService;
use App\Modules\Companies\Services\CompanyProvisioner;
use App\Modules\Inventory\Services\StockOperationsService;
use App\Modules\Treasury\Models\CashSession;
use App\Modules\Treasury\Models\PaymentMethod;
use App\Modules\Treasury\Services\CashService;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Crea empresas por el mismo camino que producción (CompanyProvisioner),
 * no insertando filas a mano.
 */
trait InteractsWithTenancy
{
    /**
     * Laravel lo invoca en setUp (setUpTraits), después de abrir la transacción
     * de RefreshDatabase: el catálogo existe en cada prueba sin depender del orden.
     */
    protected function setUpInteractsWithTenancy(): void
    {
        Artisan::call('business:sync-catalog');
    }

    /** @return array{0: User, 1: Company, 2: Membership} */
    protected function createCompany(string $tradeName = 'Ferretería Central', ?User $owner = null): array
    {
        $owner ??= User::factory()->create();
        $company = app(CompanyProvisioner::class)->provision($owner, ['trade_name' => $tradeName]);
        $membership = $this->inCompany($company, fn () => Membership::query()->where('user_id', $owner->id)->firstOrFail());

        return [$owner, $company, $membership];
    }

    /** Agrega un usuario con el rol de plantilla indicado (owner, admin, cashier…). */
    /** @param list<int> $branchIds */
    protected function addMember(Company $company, string $template, bool $allBranches = true, array $branchIds = []): User
    {
        $user = User::factory()->create();

        $this->inCompany($company, function () use ($user, $company, $template, $allBranches, $branchIds): void {
            $membership = new Membership;
            $membership->forceFill(['user_id' => $user->id, 'status' => Membership::STATUS_ACTIVE, 'all_branches' => $allBranches])->save();
            $role = Role::query()->where('template_code', $template)->firstOrFail();
            $membership->roles()->attach($role->id, ['company_id' => $company->id]);
            $membership->branches()->attach(array_fill_keys($branchIds, ['company_id' => $company->id]));
        });

        return $user;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    protected function inCompany(Company $company, callable $callback): mixed
    {
        return app(CompanyContext::class)->runAs($company, null, $callback);
    }

    protected function actingInCompany(User $user, Company $company): static
    {
        return $this->actingAs($user)->withSession([ResolveCompanyContext::SESSION_COMPANY => $company->id]);
    }

    /**
     * Para pruebas de servicios: autentica y fija el contexto de empresa
     * (todas las sucursales; sucursal de trabajo = casa matriz o la indicada).
     */
    protected function useCompany(User $user, Company $company, ?int $branchId = null): Membership
    {
        $this->actingAs($user);
        $company = $company->fresh() ?? $company; // con los valores por defecto de la base, como en una solicitud real
        $context = app(CompanyContext::class);
        $context->clear();
        $membership = $this->inCompany($company, fn () => Membership::query()->where('user_id', $user->id)->firstOrFail());
        $context->set($company, $membership);
        $branchId ??= (int) DB::table('branches')->where('company_id', $company->id)->orderBy('id')->value('id');
        $context->setBranchAccess($membership->all_branches ? null : $membership->branches()->pluck('branches.id')->map(fn ($id) => (int) $id)->all(), $branchId);
        app(PermissionResolver::class)->flush();
        app(EntitlementService::class)->flush();

        return $membership;
    }

    /** @param array<string, mixed> $overrides */
    protected function makeProduct(string $sku, string $price, array $overrides = []): Product
    {
        $unit = Unit::query()->where('code', $overrides['unit'] ?? 'UNI')->firstOrFail();
        $tax = Tax::query()->where('code', 'IVA')->firstOrFail();
        unset($overrides['unit']);

        return app(ProductService::class)->create($overrides + [
            'type' => 'product', 'sku' => $sku, 'name' => "Producto {$sku}", 'unit_id' => $unit->id, 'tax_id' => $tax->id,
            'tax_treatment' => 'taxed', 'price' => $price, 'track_stock' => true, 'allow_discount' => true,
        ]);
    }

    /** Existencia inicial vía ajuste de entrada (camino real del inventario). */
    protected function stockIn(Product $product, string $qty, string $cost, ?int $branchId = null): void
    {
        $branch = Branch::query()->findOrFail($branchId ?? app(CompanyContext::class)->currentBranchId());
        app(StockOperationsService::class)->adjust($branch, 'entry', 'Existencia inicial', [
            ['product_id' => $product->id, 'quantity' => $qty, 'unit_cost' => $cost],
        ]);
    }

    protected function openCash(string $amount = '50.00'): CashSession
    {
        $context = app(CompanyContext::class);
        $pos = PointOfSale::query()->where('branch_id', $context->currentBranchId())->firstOrFail();

        return app(CashService::class)->open($pos, $amount);
    }

    protected function method(string $code): PaymentMethod
    {
        return PaymentMethod::query()->where('code', $code)->firstOrFail();
    }

    /** Saldo del inventario en la sucursal de trabajo (o la indicada). */
    protected function stockOf(Product $product, ?int $branchId = null): string
    {
        return (string) (DB::table('stock_balances')->where('product_id', $product->id)
            ->where('branch_id', $branchId ?? app(CompanyContext::class)->currentBranchId())->value('quantity') ?? '0.0000');
    }

    protected function auditCount(Company $company, string $action): int
    {
        return DB::table('audit_log')->where('company_id', $company->id)->where('action', $action)->count();
    }

    protected function testPassword(): string
    {
        return UserFactory::PASSWORD;
    }
}
