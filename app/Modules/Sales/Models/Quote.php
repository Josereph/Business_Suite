<?php

namespace App\Modules\Sales\Models;

use App\Core\Tenancy\TenantRecord;
use App\Models\User;
use App\Modules\Branches\Models\Branch;
use App\Modules\Parties\Models\Customer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Cotización: no afecta inventario, caja ni saldos hasta convertirse en venta.
 *
 * @property Carbon $valid_until
 */
class Quote extends TenantRecord
{
    public const OPEN = 'open';

    public const CONVERTED = 'converted';

    public const CANCELLED = 'cancelled';

    protected function casts(): array
    {
        return ['valid_until' => 'date', 'prices_include_tax' => 'boolean'];
    }

    public function isExpired(): bool
    {
        return $this->status === self::OPEN && $this->valid_until->isPast() && ! $this->valid_until->isToday();
    }

    public function statusLabel(): string
    {
        if ($this->isExpired()) {
            return 'Vencida';
        }

        return ['open' => 'Vigente', 'converted' => 'Convertida en venta', 'cancelled' => 'Cancelada'][$this->status] ?? $this->status;
    }

    /** @return HasMany<QuoteItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(QuoteItem::class)->orderBy('line_no');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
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

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }
}
