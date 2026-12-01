<?php

namespace App\Modules\Parties\Models;

use App\Core\Tenancy\TenantRecord;
use App\Modules\Payables\Models\Payable;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends TenantRecord
{
    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** @return HasMany<Payable, $this> */
    public function payables(): HasMany
    {
        return $this->hasMany(Payable::class);
    }
}
