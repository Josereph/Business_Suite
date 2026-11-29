<?php

namespace App\Core\Tenancy\Concerns;

use App\Core\Tenancy\CompanyContext;
use App\Core\Tenancy\CompanyScope;
use App\Core\Tenancy\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modelo de empresa: filtro automático por company_id y asignación del
 * company_id desde el contexto al crear. company_id nunca es asignable en masa.
 *
 * @mixin Model
 */
trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope(new CompanyScope);

        static::creating(function (Model $model): void {
            $contextId = app(CompanyContext::class)->companyId();

            if ($model->getAttribute('company_id') !== null && (int) $model->getAttribute('company_id') !== $contextId) {
                throw new \LogicException('Intento de crear un registro para otra empresa.');
            }

            $model->setAttribute('company_id', $contextId);
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('company_id')) {
                throw new \LogicException('company_id es inmutable.');
            }
        });
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
