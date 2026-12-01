<?php

namespace App\Modules\Receivables\Models;

use App\Core\Tenancy\TenantRecord;
use App\Modules\Parties\Models\Customer;
use App\Modules\Sales\Models\Sale;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Saldo por cobrar: siempre entre cero y el monto original (CHECK en MySQL).
 *
 * @property Carbon $issue_date
 * @property Carbon $due_date
 */
class Receivable extends TenantRecord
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

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }
}
