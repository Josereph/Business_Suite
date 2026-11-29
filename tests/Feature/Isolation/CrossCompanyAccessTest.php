<?php

namespace Tests\Feature\Isolation;

use App\Core\Authorization\Models\Role;
use App\Core\Tenancy\CompanyContext;
use App\Core\Tenancy\Models\Company;
use App\Core\Tenancy\Models\Membership;
use App\Models\User;
use App\Modules\Branches\Models\Branch;
use App\Modules\Branches\Models\PointOfSale;
use App\Modules\Users\Services\InvitationService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\Support\InteractsWithTenancy;
use Tests\TestCase;

/**
 * CR4: un usuario intenta ver o modificar datos de otra empresa.
 *
 * Dos empresas con datos parecidos. El propietario de A usa identificadores
 * de B en cada ruta con parámetros: siempre 404 (igual que un recurso
 * inexistente) y la base de B queda intacta.
 *
 * COVERED lista las rutas cubiertas; test_every_tenant_route_with_parameters_is_covered
 * falla si se agrega una ruta de empresa con parámetros sin cubrirla aquí.
 */
class CrossCompanyAccessTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    /** Rutas del área de empresa con parámetros cubiertas por esta clase. */
    private const COVERED = [
        'branches.show', 'branches.edit', 'branches.update', 'branches.archive', 'branches.restore',
        'pos.store', 'pos.update', 'pos.archive',
        'users.edit', 'users.update', 'users.suspend', 'users.reactivate',
        'invitations.destroy',
        'roles.edit', 'roles.update', 'roles.destroy',
    ];

    private User $ownerA;

    private Company $companyA;

    private Company $companyB;

    /** @var array<string, mixed> */
    private array $b = [];

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();

        [$this->ownerA, $this->companyA] = $this->createCompany('Ferretería Central');
        [$ownerB, $this->companyB, $membershipB] = $this->createCompany('Ferretería Central');
        $this->addMember($this->companyB, 'cashier');

        $this->b = $this->inCompany($this->companyB, function () use ($ownerB, $membershipB): array {
            $branch = Branch::query()->firstOrFail();
            $archived = new Branch;
            $archived->forceFill(['code' => '0009', 'name' => 'Bodega', 'status' => Branch::ARCHIVED])->save();
            $cashier = Membership::query()->where('id', '!=', $membershipB->id)->firstOrFail();
            $this->actingAs($ownerB);
            app(CompanyContext::class)->set($this->companyB, $membershipB);
            $invitation = app(InvitationService::class)->invite('nuevo@b.test', Role::query()->where('template_code', 'seller')->firstOrFail(), true, []);

            return [
                'branch' => $branch,
                'archived' => $archived,
                'pos' => PointOfSale::query()->firstOrFail(),
                'member' => $cashier,
                'role' => Role::query()->where('template_code', 'seller')->firstOrFail(),
                'invitation' => $invitation,
                'snapshot' => $this->snapshot(),
            ];
        });
    }

    public function test_foreign_ids_respond_404_and_leave_data_untouched(): void
    {
        $b = $this->b;
        $as = fn () => $this->actingInCompany($this->ownerA, $this->companyA);

        $as()->get(route('branches.show', $b['branch']->ulid))->assertNotFound();
        $as()->get(route('branches.edit', $b['branch']->ulid))->assertNotFound();
        $as()->put(route('branches.update', $b['branch']->ulid), ['code' => 'X001', 'name' => 'Tomada'])->assertNotFound();
        $as()->post(route('branches.archive', $b['branch']->ulid), ['reason' => 'x'])->assertNotFound();
        $as()->post(route('branches.restore', $b['archived']->ulid))->assertNotFound();

        $as()->post(route('pos.store', $b['branch']->ulid), ['code' => '0099', 'name' => 'Intrusa'])->assertNotFound();
        $as()->put(route('pos.update', $b['pos']->ulid), ['code' => '0001', 'name' => 'Tomada'])->assertNotFound();
        $as()->post(route('pos.archive', $b['pos']->ulid), ['reason' => 'x'])->assertNotFound();

        $as()->get(route('users.edit', $b['member']->ulid))->assertNotFound();
        $as()->put(route('users.update', $b['member']->ulid), ['roles' => [1], 'all_branches' => 1])->assertNotFound();
        $as()->post(route('users.suspend', $b['member']->ulid), ['reason' => 'x'])->assertNotFound();
        $as()->post(route('users.reactivate', $b['member']->ulid))->assertNotFound();

        $as()->delete(route('invitations.destroy', $b['invitation']->ulid))->assertNotFound();

        $as()->get(route('roles.edit', $b['role']->id))->assertNotFound();
        $as()->put(route('roles.update', $b['role']->id), ['name' => 'Tomado', 'permissions' => []])->assertNotFound();
        $as()->delete(route('roles.destroy', $b['role']->id))->assertNotFound();

        $this->assertSame($b['snapshot'], $this->inCompany($this->companyB, fn () => $this->snapshot()), 'Los datos de la empresa B cambiaron.');
    }

    public function test_foreign_ids_in_request_bodies_are_rejected(): void
    {
        $b = $this->b;

        // Invitar con un rol de otra empresa.
        $this->actingInCompany($this->ownerA, $this->companyA)
            ->post(route('invitations.store'), ['email' => 'x@a.test', 'role' => $b['role']->id, 'all_branches' => 1])
            ->assertNotFound();

        // Asignar a un usuario propio un rol y una sucursal de otra empresa.
        $memberA = $this->inCompany($this->companyA, fn () => Membership::query()->firstOrFail());
        $this->actingInCompany($this->ownerA, $this->companyA)
            ->from(route('users.edit', $memberA->ulid))
            ->put(route('users.update', $memberA->ulid), ['roles' => [$b['role']->id], 'all_branches' => 0, 'branches' => [$b['branch']->id]])
            ->assertRedirect()->assertSessionHas('error');

        $this->assertSame(0, DB::table('membership_roles')->where('company_id', $this->companyA->id)->where('role_id', $b['role']->id)->count());

        // Cambiar a una sucursal o empresa ajena por parámetro.
        $this->actingInCompany($this->ownerA, $this->companyA)->post(route('branches.switch'), ['branch' => $b['branch']->ulid])->assertNotFound();
        $this->actingAs($this->ownerA)->post(route('companies.switch'), ['company' => $this->companyB->ulid])->assertNotFound();

        // Un company_id en el cuerpo no cambia la empresa del contexto.
        $this->actingInCompany($this->ownerA, $this->companyA)
            ->post(route('branches.store'), ['code' => '0002', 'name' => 'Nueva', 'company_id' => $this->companyB->id])
            ->assertRedirect();
        $this->assertSame(2, DB::table('branches')->where('company_id', $this->companyA->id)->count());
        $this->assertSame(2, DB::table('branches')->where('company_id', $this->companyB->id)->count());
    }

    public function test_session_company_without_membership_is_ignored(): void
    {
        // Sesión manipulada que apunta a la empresa B: no hay membresía, se descarta.
        $this->actingAs($this->ownerA)
            ->withSession(['current_company_id' => $this->companyB->id])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Ferretería Central')
            ->assertSessionHas('current_company_id', $this->companyA->id);
    }

    public function test_database_rejects_cross_company_references(): void
    {
        $memberA = $this->inCompany($this->companyA, fn () => Membership::query()->firstOrFail());

        $this->expectException(QueryException::class);
        DB::table('membership_roles')->insert([
            'company_id' => $this->companyA->id,
            'membership_id' => $memberA->id,
            'role_id' => $this->b['role']->id, // rol de la empresa B
        ]);
    }

    public function test_every_tenant_route_with_parameters_is_covered(): void
    {
        $uncovered = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $middleware = $route->gatherMiddleware();
            if (! in_array('tenant', $middleware, true) || $route->parameterNames() === []) {
                continue;
            }

            if (! in_array($route->getName(), self::COVERED, true)) {
                $uncovered[] = $route->getName() ?? $route->uri();
            }
        }

        $this->assertSame([], $uncovered, 'Rutas de empresa sin prueba de aislamiento: '.implode(', ', $uncovered));
    }

    /** @return array<string, mixed> */
    private function snapshot(): array
    {
        $id = $this->companyB->id;

        // Se normaliza a arrays: assertSame compara objetos por identidad, no por contenido.
        return json_decode((string) json_encode([
            'branches' => DB::table('branches')->where('company_id', $id)->orderBy('id')->get(['id', 'code', 'name', 'status'])->toArray(),
            'pos' => DB::table('points_of_sale')->where('company_id', $id)->orderBy('id')->get(['id', 'code', 'name', 'status'])->toArray(),
            'memberships' => DB::table('memberships')->where('company_id', $id)->orderBy('id')->get(['id', 'status', 'all_branches'])->toArray(),
            'membership_roles' => DB::table('membership_roles')->where('company_id', $id)->orderBy('id')->get(['membership_id', 'role_id'])->toArray(),
            'roles' => DB::table('roles')->where('company_id', $id)->orderBy('id')->get(['id', 'name'])->toArray(),
            'role_permissions' => DB::table('role_permissions')->where('company_id', $id)->count(),
            'invitations' => DB::table('invitations')->where('company_id', $id)->orderBy('id')->get(['id', 'revoked_at', 'accepted_at'])->toArray(),
        ]), true);
    }
}
