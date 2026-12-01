<?php

namespace App\Modules\Payables\Models;

use App\Core\Tenancy\TenantRecord;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Purchasing\Models\Purchase;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Saldo por pagar a un proveedor: entre cero y el monto original (CHECK).
 *
 * @property Carbon $issue_date
 * @property Carbon $due_date
 */
class Payable extends TenantRecord
{
    public const OPEN = 'open';

    public const PAID = 'paid';

    public const CANCELLED = 'cancelled';

    protected function casts(): array
    {
        return ['issue_date' => 'date', 'due_date' => 'date'];
    }

    public function daysOverdue(): int
    {
        return $this->status === self::OPEN && $this->due_date->isPast() ? (int) $this->due_date->diffInDays(now()->startOfDay()) : 0;
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<Purchase, $this> */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }
}
