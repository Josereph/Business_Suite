<?php

namespace App\Core\Tenancy;

use App\Core\Tenancy\Exceptions\MissingCompanyContext;
use App\Core\Tenancy\Models\Company;
use App\Core\Tenancy\Models\Membership;

/**
 * Contexto de empresa de la solicitud o del trabajo en curso.
 *
 * Solo lo establecen ResolveCompanyContext (desde la sesión y una membresía
 * activa verificada), los servicios de registro y los trabajos en cola que
 * restauran su contexto. Nunca procede de un company_id enviado por el navegador.
 */
final class CompanyContext
{
    private ?Company $company = null;

    private ?Membership $membership = null;

    /** @var list<int>|null null = todas las sucursales */
    private ?array $branchIds = null;

    private ?int $currentBranchId = null;

    public function set(Company $company, ?Membership $membership = null): void
    {
        if ($membership !== null && $membership->company_id !== $company->id) {
            throw new \LogicException('La membresía no pertenece a la empresa del contexto.');
        }

        $this->company = $company;
        $this->membership = $membership;
        $this->branchIds = null;
        $this->currentBranchId = null;
    }

    /** @param list<int>|null $branchIds null = todas */
    public function setBranchAccess(?array $branchIds, ?int $currentBranchId): void
    {
        $this->branchIds = $branchIds;
        $this->currentBranchId = $currentBranchId;
    }

    public function clear(): void
    {
        $this->company = null;
        $this->membership = null;
        $this->branchIds = null;
        $this->currentBranchId = null;
    }

    public function has(): bool
    {
        return $this->company !== null;
    }

    public function company(): Company
    {
        return $this->company ?? throw new MissingCompanyContext;
    }

    public function companyId(): int
    {
        return $this->company()->id;
    }

    public function membership(): ?Membership
    {
        return $this->membership;
    }

    /** @return list<int>|null null = todas */
    public function allowedBranchIds(): ?array
    {
        return $this->branchIds;
    }

    public function canAccessBranch(int $branchId): bool
    {
        return $this->branchIds === null || in_array($branchId, $this->branchIds, true);
    }

    public function currentBranchId(): ?int
    {
        return $this->currentBranchId;
    }

    /**
     * Ejecuta $callback con otro contexto y restaura el anterior, aunque falle.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runAs(Company $company, ?Membership $membership, callable $callback): mixed
    {
        $previous = [$this->company, $this->membership, $this->branchIds, $this->currentBranchId];

        try {
            $this->set($company, $membership);

            return $callback();
        } finally {
            [$this->company, $this->membership, $this->branchIds, $this->currentBranchId] = $previous;
        }
    }
}
