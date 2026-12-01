<?php

namespace App\Modules\Catalog\Models;

use App\Core\Tenancy\TenantRecord;

class Unit extends TenantRecord
{
    protected function casts(): array
    {
        return ['allows_decimals' => 'boolean'];
    }
}
