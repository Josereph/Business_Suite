<?php

namespace App\Modules\Expenses\Models;

use App\Core\Tenancy\TenantRecord;
use App\Models\User;
use App\Modules\Branches\Models\Branch;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Treasury\Models\PaymentMethod;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends TenantRecord
{
    public const CONFIRMED = 'confirmed';

    public const VOIDED = 'voided';

    protected function casts(): array
    {
        return ['business_date' => 'date'];
    }

    /** @return BelongsTo<ExpenseCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<PaymentMethod, $this> */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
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
