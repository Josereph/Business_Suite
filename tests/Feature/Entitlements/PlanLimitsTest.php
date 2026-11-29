<?php

namespace Tests\Feature\Entitlements;

use App\Core\Entitlements\EntitlementService;
use App\Core\Entitlements\Models\CompanyFeatureOverride;
use App\Core\Entitlements\Models\Feature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\InteractsWithTenancy;
use Tests\TestCase;

class PlanLimitsTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    public function test_branch_limit_is_enforced_on_the_server(): void
    {
        [$owner, $company] = $this->createCompany(); // plan inicial: 2 sucursales, ya tiene 1

        $this->actingInCompany($owner, $company)->post(route('branches.store'), ['code' => '0002', 'name' => 'Norte'])->assertRedirect();
        $this->actingInCompany($owner, $company)->post(route('branches.store'), ['code' => '0003', 'name' => 'Sur'])->assertSessionHas('error');

        $this->assertSame(2, DB::table('branches')->where('company_id', $company->id)->count());
    }

    public function test_authorized_overrides_raise_the_limit_until_they_expire(): void
    {
        [$owner, $company] = $this->createCompany();

        $this->inCompany($company, function () {
            $override = new CompanyFeatureOverride;
            $override->forceFill([
                'feature_id' => Feature::query()->where('code', 'branches.max')->value('id'),
                'enabled' => true, 'limit_value' => 3, 'reason' => 'Ampliación autorizada', 'expires_at' => now()->addDay(),
            ])->save();
        });

        $this->actingInCompany($owner, $company)->post(route('branches.store'), ['code' => '0002', 'name' => 'Norte'])->assertRedirect();
        $this->actingInCompany($owner, $company)->post(route('branches.store'), ['code' => '0003', 'name' => 'Sur'])->assertSessionMissing('error');
        $this->assertSame(3, DB::table('branches')->where('company_id', $company->id)->count());

        $this->travel(2)->days();
        app(EntitlementService::class)->flush();
        $this->inCompany($company, fn () => $this->assertSame(2, app(EntitlementService::class)->limit('branches.max')));
    }

    public function test_cr8_expired_subscription_blocks_writes_during_an_active_session_but_allows_reading(): void
    {
        [$owner, $company] = $this->createCompany();
        $this->actingInCompany($owner, $company)->get(route('dashboard'))->assertOk();

        // La prueba de 30 días vence mientras la sesión sigue abierta.
        $this->travel(31)->days();

        $this->actingInCompany($owner, $company)->get(route('dashboard'))->assertOk()->assertSee('La suscripción no está activa');
        $this->actingInCompany($owner, $company)->get(route('branches.index'))->assertOk();
        $this->actingInCompany($owner, $company)
            ->from(route('branches.create'))
            ->post(route('branches.store'), ['code' => '0002', 'name' => 'Norte'])
            ->assertSessionHas('error');
        $this->actingInCompany($owner, $company)
            ->postJson(route('branches.store'), ['code' => '0002', 'name' => 'Norte'])
            ->assertStatus(402);

        $this->assertSame(1, DB::table('branches')->where('company_id', $company->id)->count());
    }

    public function test_unknown_features_are_denied_by_default(): void
    {
        [, $company] = $this->createCompany();

        $this->inCompany($company, function () {
            $service = app(EntitlementService::class);
            $this->assertFalse($service->enabled('modulo.inexistente'));
            $this->assertSame(0, $service->limit('modulo.inexistente'));
        });
    }
}
