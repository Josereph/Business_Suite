<?php

namespace App\Modules\Companies\Services;

use App\Core\Audit\AuditLogger;
use App\Core\Authorization\Models\Role;
use App\Core\Authorization\PermissionCatalog;
use App\Core\Entitlements\Models\Plan;
use App\Core\Entitlements\Models\Subscription;
use App\Core\Tenancy\CompanyContext;
use App\Core\Tenancy\Models\Company;
use App\Core\Tenancy\Models\Membership;
use App\Models\User;
use App\Modules\Branches\Models\Branch;
use App\Modules\Branches\Models\PointOfSale;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Crea una empresa completa y operable en una sola transacción:
 * empresa, suscripción, roles iniciales, membresía del propietario,
 * sucursal principal y primer punto de venta.
 */
class CompanyProvisioner
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly PermissionCatalog $catalog,
        private readonly AuditLogger $audit,
        private readonly CompanyDefaults $defaults,
    ) {}

    /**
     * @param  array{trade_name: string, legal_name?: string|null, nit?: string|null, nrc?: string|null, email?: string|null, phone?: string|null}  $data
     */
    public function provision(User $owner, array $data, ?string $planCode = null): Company
    {
        $planCode ??= (string) config('entitlements.registration_plan');

        /** @var Plan|null $plan */
        $plan = Plan::query()->where('code', $planCode)->where('is_active', true)->first();

        if ($plan === null) {
            throw new RuntimeException("El plan de registro '{$planCode}' no existe o está inactivo. Ejecuta php artisan business:sync-catalog.");
        }

        return DB::transaction(function () use ($owner, $data, $plan): Company {
            $company = new Company;
            $company->fill($data);
            $company->forceFill([
                'country_code' => config('business.default_country'),
                'currency' => config('business.default_currency'),
                'timezone' => config('business.default_timezone'),
                'date_format' => config('business.default_date_format'),
                'locale' => config('business.default_locale'),
                'prices_include_tax' => true,
                'status' => Company::STATUS_ACTIVE,
            ])->save();

            return $this->context->runAs($company, null, function () use ($company, $owner, $plan): Company {
                $subscription = new Subscription;
                $subscription->forceFill([
                    'plan_id' => $plan->id,
                    'status' => $plan->trial_days > 0 ? Subscription::TRIALING : Subscription::ACTIVE,
                    'trial_ends_at' => $plan->trial_days > 0 ? now()->addDays($plan->trial_days) : null,
                    'current_period_start' => now(),
                    'current_period_end' => $plan->trial_days > 0 ? now()->addDays($plan->trial_days) : now()->addMonth(),
                ])->save();

                DB::table('subscription_status_history')->insert([
                    'company_id' => $company->id,
                    'subscription_id' => $subscription->id,
                    'from_status' => null,
                    'to_status' => $subscription->status,
                    'reason' => 'Alta de empresa',
                    'changed_by_user_id' => $owner->id,
                ]);

                $roles = $this->createTemplateRoles();

                $membership = new Membership;
                $membership->forceFill([
                    'user_id' => $owner->id,
                    'status' => Membership::STATUS_ACTIVE,
                    'all_branches' => true,
                ])->save();
                $membership->roles()->attach($roles['owner']->id, ['company_id' => $company->id]);

                $branch = new Branch;
                $branch->forceFill(['code' => '0001', 'name' => 'Casa matriz', 'status' => Branch::ACTIVE])->save();

                $pos = new PointOfSale;
                $pos->forceFill(['branch_id' => $branch->id, 'code' => '0001', 'name' => 'Caja principal', 'status' => PointOfSale::ACTIVE])->save();

                $this->defaults->ensure($company);

                $this->context->set($company, $membership);
                $this->audit->record('company.created', $company, null, [
                    'trade_name' => $company->trade_name,
                    'plan' => $plan->code,
                    'owner_user_id' => $owner->id,
                ]);

                return $company;
            });
        });
    }

    /** @return array<string, Role> template_code => rol */
    public function createTemplateRoles(): array
    {
        $companyId = $this->context->companyId();
        $roles = [];

        foreach ((array) config('permissions.role_templates') as $code => $template) {
            $role = new Role;
            $role->forceFill([
                'template_code' => $code,
                'name' => $template['name'],
                'description' => $template['description'] ?? null,
                'is_owner' => (bool) ($template['is_owner'] ?? false),
            ])->save();

            if (! $role->is_owner) {
                $ids = $this->catalog->ids($this->catalog->expand($template['permissions']));
                $role->permissions()->attach(array_fill_keys(array_values($ids), ['company_id' => $companyId]));
            }

            $roles[$code] = $role;
        }

        return $roles;
    }
}
