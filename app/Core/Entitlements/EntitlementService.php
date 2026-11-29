<?php

namespace App\Core\Entitlements;

use App\Core\Entitlements\Exceptions\PlanLimitReached;
use App\Core\Entitlements\Exceptions\SubscriptionNotOperative;
use App\Core\Entitlements\Models\CompanyFeatureOverride;
use App\Core\Entitlements\Models\Feature;
use App\Core\Entitlements\Models\Subscription;
use App\Core\Tenancy\CompanyContext;
use Illuminate\Support\Facades\DB;

/**
 * Servicio central de límites y características de plan (prompt Fase 2 §27.2).
 *
 * Los módulos no consultan planes directamente: preguntan aquí. Se evalúa
 * siempre en el servidor y para la empresa del contexto.
 *
 * Precedencia: excepción vigente de la empresa > característica del plan > denegado.
 */
class EntitlementService
{
    /** @var array<int, array<string, array{enabled: bool, limit: int|null}>> */
    private array $cache = [];

    public function __construct(private readonly CompanyContext $context) {}

    public function subscription(): ?Subscription
    {
        return Subscription::query()->latest('id')->first();
    }

    public function isOperative(): bool
    {
        $subscription = $this->subscription();

        if ($subscription === null || ! in_array($subscription->status, Subscription::OPERATIVE, true)) {
            return false;
        }

        // Las fechas mandan aunque la tarea programada aún no haya cambiado el estado.
        $now = now();
        $inGrace = $subscription->grace_ends_at !== null && $subscription->grace_ends_at->isAfter($now);

        return match ($subscription->status) {
            Subscription::TRIALING => $subscription->trial_ends_at === null || $subscription->trial_ends_at->isAfter($now) || $inGrace,
            Subscription::ACTIVE => $subscription->current_period_end === null || $subscription->current_period_end->isAfter($now) || $inGrace,
            default => $inGrace, // past_due: solo durante el período de gracia
        };
    }

    /** @throws SubscriptionNotOperative */
    public function assertOperative(): void
    {
        if (! $this->isOperative()) {
            throw new SubscriptionNotOperative;
        }
    }

    public function enabled(string $feature): bool
    {
        return $this->resolve($feature)['enabled'];
    }

    /** null = sin límite. */
    public function limit(string $feature): ?int
    {
        $resolved = $this->resolve($feature);

        return $resolved['enabled'] ? $resolved['limit'] : 0;
    }

    /**
     * Comprueba que se puede agregar $adding unidades sobre $current.
     *
     * @throws PlanLimitReached
     * @throws SubscriptionNotOperative
     */
    public function assertCanAdd(string $feature, int $current, int $adding = 1): void
    {
        $this->assertOperative();

        $limit = $this->limit($feature);

        if ($limit !== null && $current + $adding > $limit) {
            throw new PlanLimitReached($feature, $limit);
        }
    }

    public function flush(): void
    {
        $this->cache = [];
    }

    /** @return array{enabled: bool, limit: int|null} */
    private function resolve(string $feature): array
    {
        $companyId = $this->context->companyId();

        if (! isset($this->cache[$companyId])) {
            $this->cache[$companyId] = $this->load();
        }

        return $this->cache[$companyId][$feature] ?? ['enabled' => false, 'limit' => 0];
    }

    /** @return array<string, array{enabled: bool, limit: int|null}> */
    private function load(): array
    {
        $resolved = [];
        $subscription = $this->subscription();

        if ($subscription !== null) {
            $rows = DB::table('plan_features')
                ->join('features', 'features.id', '=', 'plan_features.feature_id')
                ->where('plan_features.plan_id', $subscription->plan_id)
                ->get(['features.code', 'features.type', 'plan_features.enabled', 'plan_features.limit_value']);

            foreach ($rows as $row) {
                $resolved[$row->code] = [
                    'enabled' => (bool) $row->enabled,
                    'limit' => $row->type === Feature::TYPE_LIMIT && $row->limit_value !== null ? (int) $row->limit_value : null,
                ];
            }
        }

        $overrides = CompanyFeatureOverride::query()
            ->join('features', 'features.id', '=', 'company_feature_overrides.feature_id')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->get(['features.code', 'features.type', 'company_feature_overrides.enabled', 'company_feature_overrides.limit_value']);

        foreach ($overrides as $override) {
            $resolved[(string) $override->getAttribute('code')] = [
                'enabled' => (bool) $override->enabled,
                'limit' => $override->getAttribute('type') === Feature::TYPE_LIMIT && $override->limit_value !== null ? (int) $override->limit_value : null,
            ];
        }

        return $resolved;
    }
}
