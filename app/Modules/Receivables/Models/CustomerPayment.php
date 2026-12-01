<?php

namespace App\Modules\Receivables\Models;

use App\Core\Tenancy\TenantRecord;
use App\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Modules\Treasury\Models\PaymentMethod;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Cobro a un cliente. Lo no aplicado a saldos queda como anticipo (saldo a favor). */
class CustomerPayment extends TenantRecord
{
    protected function casts(): array
    {
        return ['business_date' => 'date'];
    }

    /** @return HasMany<PaymentAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<PaymentMethod, $this> */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
