<?php

namespace App\Modules\Companies\Services;

use App\Core\Audit\AuditLogger;
use App\Core\Entitlements\EntitlementService;
use App\Core\Tenancy\CompanyContext;
use App\Core\Tenancy\Models\Company;
use Illuminate\Support\Facades\DB;

/**
 * Datos y configuración de la empresa. Los documentos históricos guardan su
 * propia copia de estos datos, así que cambiarlos aquí no los altera.
 */
class CompanySettingsService
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly EntitlementService $entitlements,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array<string, mixed> $data */
    public function update(array $data): Company
    {
        $this->entitlements->assertOperative();
        $company = $this->context->company();

        return DB::transaction(function () use ($company, $data): Company {
            $original = $company->getAttributes();
            $company->fill(array_intersect_key($data, array_flip(Company::EDITABLE)))->save();
            $this->audit->recordChanges('company.updated', $company, $original);

            return $company;
        });
    }
}
