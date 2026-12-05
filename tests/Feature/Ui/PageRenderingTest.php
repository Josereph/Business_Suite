<?php

namespace Tests\Feature\Ui;

use App\Core\Authorization\Models\Role;
use App\Core\Tenancy\Models\Membership;
use App\Modules\Branches\Models\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\Support\InteractsWithTenancy;
use Tests\TestCase;

/**
 * Cada pantalla GET se renderiza sin errores para cada tipo de usuario, y
 * todas llevan la política de contenido sin scripts en línea.
 */
class PageRenderingTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    public function test_every_company_page_renders_for_the_owner_and_has_a_strict_csp(): void
    {
        Notification::fake();
        [$owner, $company] = $this->createCompany();
        $this->addMember($company, 'cashier');

        [$branch, $member, $role] = $this->inCompany($company, fn () => [
            Branch::query()->firstOrFail(),
            Membership::query()->firstOrFail(),
            Role::query()->where('template_code', 'cashier')->firstOrFail(),
        ]);

        $pages = [
            route('dashboard'), route('company.edit'),
            route('branches.index'), route('branches.index', ['status' => 'archived']), route('branches.create'),
            route('branches.show', $branch->ulid), route('branches.edit', $branch->ulid),
            route('users.index'), route('users.index', ['q' => 'a', 'status' => 'active']), route('users.edit', $member->ulid),
            route('roles.index'), route('roles.create'), route('roles.edit', $role->ulid),
            route('audit.index'), route('audit.index', ['action' => 'company', 'from' => '2026-01-01', 'to' => '2026-12-31']),
            route('account.security'), route('companies.select'),
        ];

        foreach ($pages as $url) {
            $response = $this->actingInCompany($owner, $company)->get($url);
            $response->assertOk();
            $csp = (string) $response->headers->get('Content-Security-Policy');
            $this->assertStringNotContainsString('unsafe-inline', $csp, $url);
            $this->assertStringContainsString("frame-ancestors 'none'", $csp, $url);
            $this->assertDoesNotMatchRegularExpression('/<script(?![^>]*\bnonce=)(?![^>]*\bsrc=)[^>]*>/i', (string) $response->getContent(), "Script en línea sin nonce en {$url}");
            $this->assertDoesNotMatchRegularExpression('/\sstyle="/i', (string) $response->getContent(), "Atributo style en línea en {$url}");
        }
    }

    public function test_a_cashier_sees_only_permitted_navigation(): void
    {
        [, $company] = $this->createCompany();
        $cashier = $this->addMember($company, 'cashier');

        $this->actingInCompany($cashier, $company)->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('branches.index'))
            ->assertDontSee(route('users.index'))
            ->assertDontSee(route('roles.index'))
            ->assertDontSee(route('audit.index'));
    }

    public function test_guest_pages_render(): void
    {
        foreach (['home', 'login', 'register', 'password.request'] as $name) {
            $this->get(route($name))->assertOk();
        }

        $this->get(route('password.reset', ['token' => 'x', 'email' => 'a@b.test']))->assertOk();
        $this->get(route('register.sent'))->assertRedirect(route('register'));
        $this->withSession(['registered_email' => 'a@b.test'])->get(route('register.sent'))->assertOk()->assertSee('a@b.test');
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_every_get_route_is_exercised_by_this_class(): void
    {
        $exercised = [
            'home', 'login', 'register', 'register.sent', 'password.request', 'password.reset', 'dashboard', 'company.edit',
            'branches.index', 'branches.create', 'branches.show', 'branches.edit', 'users.index', 'users.edit',
            'roles.index', 'roles.create', 'roles.edit', 'audit.index', 'account.security', 'companies.select',
            // Cubiertas en otras pruebas: verificación (RegistrationAndLoginTest) e invitaciones (InvitationTest).
            'verification.notice', 'verification.verify', 'invitations.show',
        ];

        $missing = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $name = $route->getName();
            // Las del área de empresa las recorre BusinessRoutesTest, todas y con datos.
            if (in_array('GET', $route->methods(), true) && ! in_array('tenant', $route->gatherMiddleware(), true) && $name !== null && ! in_array($name, $exercised, true) && ! str_starts_with($name, 'storage.')) {
                $missing[] = $name;
            }
        }

        $this->assertSame([], $missing, 'Pantallas sin prueba de renderizado: '.implode(', ', $missing));
    }
}
