<?php

namespace App\Modules\Sales\Models;

use App\Core\Tenancy\TenantRecord;
use App\Models\User;
use App\Modules\Branches\Models\Branch;
use App\Modules\Branches\Models\PointOfSale;
use App\Modules\Parties\Models\Customer;
use App\Modules\Receivables\Models\Receivable;
use App\Modules\Treasury\Models\CashSession;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Venta confirmada (comprobante interno). Lo confirmado no se edita: se
 * anula o se devuelve con documentos compensatorios.
 */
class Sale extends TenantRecord
{
    public const COMPLETED = 'completed';

    public const VOIDED = 'voided';

    protected function casts(): array
    {
        return ['business_date' => 'date', 'voided_at' => 'datetime', 'prices_include_tax' => 'boolean'];
    }

    public function isVoided(): bool
    {
        return $this->status === self::VOIDED;
    }

    public function displayNumber(): string
    {
        return str_pad((string) $this->number, 8, '0', STR_PAD_LEFT);
    }

    /** @return HasMany<SaleItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class)->orderBy('line_no');
    }

    /** @return HasMany<SalePayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(SalePayment::class);
    }

    /** @return HasMany<SaleReturn, $this> */
    public function returns(): HasMany
    {
        return $this->hasMany(SaleReturn::class);
    }

    /** @return HasOne<Receivable, $this> */
    public function receivable(): HasOne
    {
        return $this->hasOne(Receivable::class);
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

    /** @return BelongsTo<PointOfSale, $this> */
    public function pointOfSale(): BelongsTo
    {
        return $this->belongsTo(PointOfSale::class);
    }

    /** @return BelongsTo<CashSession, $this> */
    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
