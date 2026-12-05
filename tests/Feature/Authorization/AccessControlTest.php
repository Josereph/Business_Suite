<?php

namespace Tests\Feature\Authorization;

use App\Core\Authorization\Models\Role;
use App\Core\Tenancy\Models\Membership;
use App\Modules\Branches\Models\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Support\InteractsWithTenancy;
use Tests\TestCase;

/**
 * Permisos evaluados en el servidor, sin escalamiento de privilegios,
 * último propietario protegido y retiro de acceso con sesión activa.
 */
class AccessControlTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    public function test_permissions_are_enforced_on_the_server_not_only_hidden(): void
    {
        [, $company] = $this->createCompany();
        $cashier = $this->addMember($company, 'cashier');

        $this->actingInCompany($cashier, $company)->get(route('dashboard'))->assertOk()->assertDontSee(route('users.index'));
        $this->actingInCompany($cashier, $company)->get(route('users.index'))->assertForbidden();
        $this->actingInCompany($cashier, $company)->get(route('audit.index'))->assertForbidden();
        $this->actingInCompany($cashier, $company)->put(route('company.update'), ['trade_name' => 'Hackeada', 'timezone' => 'UTC', 'date_format' => 'd/m/Y'])->assertForbidden();
        $this->actingInCompany($cashier, $company)->post(route('branches.store'), ['code' => '0002', 'name' => 'X'])->assertForbidden();

        $this->assertSame('Ferretería Central', DB::table('companies')->where('id', $company->id)->value('trade_name'));
    }

    public function test_nobody_grants_permissions_they_do_not_hold(): void
    {
        [, $company] = $this->createCompany();
        $manager = $this->addMember($company, 'manager');

        // Un gerente al que se le da roles.manage, pero no tiene audit.view... sí lo tiene; usamos subscription.view, que no tiene.
        $this->inCompany($company, function () {
            $role = Role::query()->where('template_code', 'manager')->firstOrFail();
            $role->permissions()->attach(DB::table('permissions')->where('code', 'roles.manage')->value('id'), ['company_id' => $role->company_id]);
        });

        $this->actingInCompany($manager, $company)
            ->from(route('roles.create'))
            ->post(route('roles.store'), ['name' => 'Escalado', 'permissions' => ['subscription.view', 'company.view']])
            ->assertSessionHas('error');

        $this->assertFalse(DB::table('roles')->where('company_id', $company->id)->where('name', 'Escalado')->exists());

        // Con permisos que sí tiene, funciona.
        $this->actingInCompany($manager, $company)
            ->post(route('roles.store'), ['name' => 'Lectura', 'permissions' => ['company.view', 'branches.view']])
            ->assertRedirect();
        $this->assertTrue(DB::table('roles')->where('company_id', $company->id)->where('name', 'Lectura')->exists());
    }

    public function test_only_owners_grant_the_owner_role_and_the_last_owner_is_protected(): void
    {
        [$owner, $company, $ownerMembership] = $this->createCompany();
        $admin = $this->addMember($company, 'admin');
        [$adminMembership, $ownerRole, $adminRole] = $this->inCompany($company, fn () => [
            Membership::query()->where('user_id', $admin->id)->firstOrFail(),
            Role::query()->where('is_owner', true)->firstOrFail(),
            Role::query()->where('template_code', 'admin')->firstOrFail(),
        ]);

        // Un administrador no puede hacerse propietario.
        $this->actingInCompany($admin, $company)
            ->put(route('users.update', $adminMembership->ulid), ['roles' => [$ownerRole->ulid], 'all_branches' => 1])
            ->assertSessionHas('error');

        // El único propietario no puede quitarse el rol.
        $this->actingInCompany($owner, $company)
            ->put(route('users.update', $ownerMembership->ulid), ['roles' => [$adminRole->ulid], 'all_branches' => 1])
            ->assertSessionHas('error');

        // Ni ser suspendido por un administrador.
        $this->actingInCompany($admin, $company)
            ->post(route('users.suspend', $ownerMembership->ulid), ['reason' => 'prueba'])
            ->assertSessionHas('error');

        $this->assertSame('active', DB::table('memberships')->where('id', $ownerMembership->id)->value('status'));

        // Con un segundo propietario, sí puede dejar de serlo.
        $this->actingInCompany($owner, $company)
            ->put(route('users.update', $adminMembership->ulid), ['roles' => [$ownerRole->ulid], 'all_branches' => 1])
            ->assertSessionHas('status');
        $this->actingInCompany($owner, $company)
            ->put(route('users.update', $ownerMembership->ulid), ['roles' => [$adminRole->ulid], 'all_branches' => 1])
            ->assertSessionHas('status');
        $this->assertSame(2, $this->auditCount($company, 'membership.updated'));
    }

    public function test_suspended_members_lose_access_on_their_next_request(): void
    {
        [$owner, $company] = $this->createCompany();
        $cashier = $this->addMember($company, 'cashier');
        $membership = $this->inCompany($company, fn () => Membership::query()->where('user_id', $cashier->id)->firstOrFail());

        $this->actingInCompany($cashier, $company)->get(route('dashboard'))->assertOk();

        $this->actingInCompany($owner, $company)
            ->post(route('users.suspend', $membership->ulid), ['reason' => 'Fin de contrato'])
            ->assertRedirect(route('users.index'));

        // Misma sesión del cajero: ya no tiene empresa.
        $this->actingInCompany($cashier, $company)->get(route('dashboard'))->assertRedirect(route('companies.select'));
        $this->assertSame(1, $this->auditCount($company, 'membership.suspended'));
        $this->assertSame('Fin de contrato', DB::table('audit_log')->where('action', 'membership.suspended')->value('reason'));
    }

    public function test_branch_restricted_users_only_reach_their_branches(): void
    {
        [$owner, $company] = $this->createCompany();
        $this->actingInCompany($owner, $company)->post(route('branches.store'), ['code' => '0002', 'name' => 'Sucursal Norte'])->assertRedirect();
        [$main, $north] = $this->inCompany($company, fn () => [
            Branch::query()->where('code', '0001')->firstOrFail(),
            Branch::query()->where('code', '0002')->firstOrFail(),
        ]);

        $supervisor = $this->addMember($company, 'supervisor', allBranches: false, branchIds: [$north->id]);

        $this->actingInCompany($supervisor, $company)->get(route('branches.show', $north->ulid))->assertOk();
        $this->actingInCompany($supervisor, $company)->get(route('branches.show', $main->ulid))->assertNotFound();
        $this->actingInCompany($supervisor, $company)->post(route('branches.switch'), ['branch' => $main->ulid])->assertNotFound();
        $this->actingInCompany($supervisor, $company)->get(route('branches.index'))->assertOk()
            ->assertSee('Sucursal Norte')->assertDontSee('Casa matriz');
    }
}
