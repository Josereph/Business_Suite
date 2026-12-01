<?php

namespace App\Modules\Inventory\Models;

use App\Core\Tenancy\TenantRecord;
use App\Models\User;
use App\Modules\Branches\Models\Branch;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockAdjustment extends TenantRecord
{
    public const KINDS = ['entry' => 'Entrada', 'exit' => 'Salida', 'waste' => 'Merma', 'count' => 'Conteo físico'];

    protected function casts(): array
    {
        return ['business_date' => 'date'];
    }

    /** @return HasMany<StockAdjustmentLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(StockAdjustmentLine::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
