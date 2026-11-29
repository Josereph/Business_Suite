<?php

namespace App\Core\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Filtro obligatorio por empresa. Si no hay contexto, falla en vez de
 * devolver datos de todas las empresas.
 *
 * @implements Scope<Model>
 */
class CompanyScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $builder->where($model->qualifyColumn('company_id'), app(CompanyContext::class)->companyId());
    }
}
