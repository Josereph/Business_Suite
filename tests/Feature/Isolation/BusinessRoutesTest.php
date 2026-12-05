<?php

namespace Tests\Feature\Isolation;

use App\Modules\Reports\Http\Controllers\ReportController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RouteObject;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\Support\BuildsBusinessScenario;
use Tests\TestCase;

/**
 * Recorre automáticamente TODAS las rutas de empresa (CR4): una ruta nueva
 * queda cubierta sola, y un parámetro sin registro de prueba hace fallar.
 */
class BusinessRoutesTest extends TestCase
{
    use BuildsBusinessScenario, RefreshDatabase;

    /** Parámetros que no identifican registros de empresa. */
    private const FIXED = ['report' => 'ventas', 'type' => 'category'];

    /** Cuerpos válidos: el 404 debe venir del registro ajeno, no de la validación. */
    private const BODY = [
        'reason' => 'x', 'code' => 'X001', 'name' => 'X', 'roles' => ['01ARZ3NDEKTSV4RRFFQ69G5FAV'], 'all_branches' => 1, 'type' => 'product', 'sku' => 'X', 'price' => '1',
        'tax_treatment' => 'exempt', 'unit' => '01ARZ3NDEKTSV4RRFFQ69G5FAV', 'factor' => '2', 'rate_percent' => '1', 'kind' => 'person', 'body' => 'x',
        'received' => ['1' => '1'], 'counted' => ['1' => '1'], 'refund_type' => 'cash', 'idempotency_key' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        'items' => ['1' => ['quantity' => '1']], 'valid_until' => '2099-01-01', 'quantities' => ['1' => '1'], 'method' => '01ARZ3NDEKTSV4RRFFQ69G5FAV', 'amount' => '1',
        'lines' => [['product' => '01ARZ3NDEKTSV4RRFFQ69G5FAV', 'quantity' => '1']],
    ];

    /** @return list<RouteObject> */
    private function tenantRoutes(): array
    {
        return array_values(array_filter(Route::getRoutes()->getRoutes(), fn (RouteObject $r) => in_array('tenant', $r->gatherMiddleware(), true)));
    }

    /**
     * @param  array<string, string|int>  $records
     * @return array<string, string|int>
     */
    private function parameters(RouteObject $route, array $records): array
    {
        $values = [];

        foreach ($route->parameterNames() as $name) {
            $key = $name === 'ulid' && str_starts_with((string) $route->getName(), 'taxes.') ? 'tax' : $name;
            $this->assertTrue(isset(self::FIXED[$key]) || isset($records[$key]), "Parámetro {{$name}} de {$route->getName()} sin registro de prueba");
            $values[$name] = self::FIXED[$key] ?? $records[$key];
        }

        return $values;
    }

    public function test_every_route_with_a_foreign_record_answers_404_and_changes_nothing(): void
    {
        Notification::fake();
        [$ownerA, $companyA] = $this->createCompany();
        [$ownerB, $companyB] = $this->createCompany();
        $records = $this->buildScenario($ownerB, $companyB);
        $before = $this->snapshot($companyB->id);
        $checked = 0;

        foreach ($this->tenantRoutes() as $route) {
            if (array_diff($route->parameterNames(), array_keys(self::FIXED)) === []) {
                continue;
            }

            $method = $route->methods()[0];
            $response = $this->actingInCompany($ownerA, $companyA)->call($method, route((string) $route->getName(), $this->parameters($route, $records)), $method === 'GET' ? [] : self::BODY);
            $this->assertSame(404, $response->getStatusCode(), "{$method} {$route->getName()} respondió {$response->getStatusCode()}");
            $checked++;
        }

        $this->assertGreaterThan(60, $checked);
        $this->assertSame($before, $this->snapshot($companyB->id));
    }

    public function test_every_page_renders_with_data_for_the_owner_without_inline_code(): void
    {
        Notification::fake();
        [$owner, $company] = $this->createCompany();
        $records = $this->buildScenario($owner, $company);

        foreach ($this->tenantRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true)) {
                continue;
            }

            $urls = $route->getName() === 'reports.show'
                ? array_map(fn (string $r) => route('reports.show', $r), array_keys(ReportController::REPORTS))
                : [route((string) $route->getName(), $this->parameters($route, $records))];

            foreach ($urls as $url) {
                $response = $this->actingInCompany($owner, $company)->get($url);
                $this->assertSame(200, $response->getStatusCode(), "{$url}: ".($response->exceptions->last()?->getMessage() ?? ''));
                $html = (string) $response->getContent();
                $this->assertDoesNotMatchRegularExpression('/\sstyle="|\son[a-z]+="/i', $html, "Código en línea en {$url}");
            }
        }

        foreach ([route('catalog.setup', ['tab' => 'tax']), route('catalog.setup', ['tab' => 'unit']), route('purchases.create', ['orden' => $records['order']]), route('pos.terminal', ['cotizacion' => $records['quote']])] as $url) {
            $this->actingInCompany($owner, $company)->get($url)->assertOk();
        }
    }

    public function test_every_page_renders_for_a_new_company_without_data(): void
    {
        [$owner, $company] = $this->createCompany();

        foreach ($this->tenantRoutes() as $route) {
            $required = array_diff($route->parameterNames(), ['report']);
            if (! in_array('GET', $route->methods(), true) || $required !== [] || $route->getName() === 'pos.terminal') {
                continue;
            }

            $response = $this->actingInCompany($owner, $company)->get(route((string) $route->getName(), $this->parameters($route, [])));
            $this->assertSame(200, $response->getStatusCode(), "{$route->getName()}: ".($response->exceptions->last()?->getMessage() ?? ''));
        }

        $this->actingInCompany($owner, $company)->get(route('pos.terminal'))->assertRedirect(route('cash.mine'));
    }

    public function test_every_route_requires_a_session_and_company(): void
    {
        foreach ($this->tenantRoutes() as $route) {
            $middleware = $route->gatherMiddleware();
            $this->assertContains('auth', $middleware, (string) $route->getName());
            $this->assertContains('subscription', $middleware, (string) $route->getName());

            if (! in_array($route->getName(), ['dashboard', 'branches.switch'], true)) {
                $this->assertNotEmpty(preg_grep('/^can:/', array_filter($middleware, 'is_string')), "{$route->getName()} sin permiso");
            }
        }
    }

    /** @return array<string, string> tabla => huella de sus filas */
    private function snapshot(int $companyId): array
    {
        $tables = DB::select("SELECT TABLE_NAME AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'company_id' ORDER BY TABLE_NAME");
        $result = [];

        foreach ($tables as $row) {
            $result[$row->t] = hash('sha256', (string) DB::table($row->t)->where('company_id', $companyId)->orderBy('id')->get()->toJson());
        }

        return $result;
    }
}
