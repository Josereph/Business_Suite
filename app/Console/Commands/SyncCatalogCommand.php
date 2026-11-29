<?php

namespace App\Console\Commands;

use App\Core\Authorization\PermissionCatalog;
use App\Core\Entitlements\Models\Feature;
use App\Core\Entitlements\Models\Plan;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Sincroniza los catálogos del sistema (permisos y características) con su
 * definición en config/. Son datos iniciales legítimos del sistema, no datos
 * de demostración. Crea el plan provisional "inicial" solo si no existe.
 */
class SyncCatalogCommand extends Command
{
    protected $signature = 'business:sync-catalog';

    protected $description = 'Sincroniza permisos, características y el plan provisional de registro';

    public function handle(PermissionCatalog $permissions): int
    {
        DB::transaction(function () use ($permissions): void {
            $this->info('Permisos: '.$permissions->sync());

            foreach ((array) config('entitlements.features') as $code => [$type, $name]) {
                Feature::query()->updateOrCreate(['code' => $code], ['type' => $type, 'name' => $name]);
            }
            $this->info('Características: '.count((array) config('entitlements.features')));

            $definition = (array) config('entitlements.bootstrap_plan');

            if (! Plan::query()->where('code', $definition['code'])->exists()) {
                $plan = Plan::query()->create([
                    'code' => $definition['code'],
                    'name' => $definition['name'],
                    'description' => 'Plan provisional para operar mientras se define la matriz comercial (pendiente P1).',
                    'is_public' => false,
                    'is_active' => true,
                    'trial_days' => $definition['trial_days'],
                ]);

                foreach ($definition['features'] as $code => $limit) {
                    $plan->features()->attach(Feature::query()->where('code', $code)->value('id'), [
                        'enabled' => true,
                        'limit_value' => $limit,
                    ]);
                }

                $this->info("Plan '{$plan->code}' creado.");
            }
        });

        return self::SUCCESS;
    }
}
