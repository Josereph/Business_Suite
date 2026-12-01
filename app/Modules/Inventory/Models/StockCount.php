<?php

namespace App\Modules\Inventory\Models;

use App\Core\Tenancy\TenantRecord;
use App\Models\User;
use App\Modules\Branches\Models\Branch;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockCount extends TenantRecord
{
    public const OPEN = 'open';

    public const APPROVED = 'approved';

    public const CANCELLED = 'cancelled';

    protected function casts(): array
    {
        return ['approved_at' => 'datetime'];
    }

    /** @return HasMany<StockCountLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(StockCountLine::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
