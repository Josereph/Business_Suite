<?php

namespace App\Modules\Purchasing\Models;

use App\Core\Tenancy\TenantRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupplierReturn extends TenantRecord
{
    protected function casts(): array
    {
        return ['business_date' => 'date'];
    }

    /** @return HasMany<SupplierReturnLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(SupplierReturnLine::class);
    }

    /** @return BelongsTo<Purchase, $this> */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
