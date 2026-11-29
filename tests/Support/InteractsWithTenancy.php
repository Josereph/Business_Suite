<?php

namespace Tests\Support;

use App\Core\Authorization\Models\Role;
use App\Core\Tenancy\CompanyContext;
use App\Core\Tenancy\Middleware\ResolveCompanyContext;
use App\Core\Tenancy\Models\Company;
use App\Core\Tenancy\Models\Membership;
use App\Models\User;
use App\Modules\Companies\Services\CompanyProvisioner;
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

    protected function auditCount(Company $company, string $action): int
    {
        return DB::table('audit_log')->where('company_id', $company->id)->where('action', $action)->count();
    }

    protected function testPassword(): string
    {
        return UserFactory::PASSWORD;
    }
}
