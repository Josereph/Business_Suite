<?php

namespace App\Core\Tenancy;

use App\Core\Tenancy\Models\Company;
use App\Core\Tenancy\Models\Membership;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Consultas de membresías de un usuario a través de empresas.
 *
 * Es el único lugar, fuera del módulo Platform, donde se omite el filtro por
 * empresa: un usuario necesita ver sus propias membresías para elegir con
 * cuál trabajar. Siempre filtra por user_id. Ver ArchitectureTest.
 */
class MembershipDirectory
{
    /** @return Collection<int, Membership> membresías activas con su empresa activa */
    public function activeFor(User $user): Collection
    {
        return Membership::withoutGlobalScope(CompanyScope::class)
            ->where('memberships.user_id', $user->id)
            ->where('memberships.status', Membership::STATUS_ACTIVE)
            ->join('companies', 'companies.id', '=', 'memberships.company_id')
            ->where('companies.status', Company::STATUS_ACTIVE)
            ->orderBy('companies.trade_name')
            ->select('memberships.*')
            ->get();
    }

    public function activeMembership(User $user, int $companyId): ?Membership
    {
        return Membership::withoutGlobalScope(CompanyScope::class)
            ->where('user_id', $user->id)
            ->where('company_id', $companyId)
            ->where('status', Membership::STATUS_ACTIVE)
            ->first();
    }

    /** @return Collection<int, Company> */
    public function companiesFor(User $user): Collection
    {
        $ids = $this->activeFor($user)->pluck('company_id');

        return Company::query()->whereIn('id', $ids)->orderBy('trade_name')->get();
    }
}
