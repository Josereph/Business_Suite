<?php

namespace App\Modules\Catalog\Models;

use App\Core\Money\Dec;
use App\Core\Tenancy\TenantRecord;

/**
 * Impuesto configurable por empresa. La tasa se guarda como fracción
 * (0.1300 = 13 %). Cada cambio de tasa queda en tax_rate_history; los
 * documentos guardan la tasa vigente al emitirse.
 */
class Tax extends TenantRecord
{
    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    public function percent(): string
    {
        return rtrim(rtrim(Dec::round(Dec::of((string) $this->rate)->multipliedBy(100), 2), '0'), '.');
    }
}
