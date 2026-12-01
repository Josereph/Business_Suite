<?php

namespace App\Modules\Receivables\Models;

use App\Core\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentAllocation extends TenantModel
{
    public const UPDATED_AT = null;

    /** @return BelongsTo<Receivable, $this> */
    public function receivable(): BelongsTo
    {
        return $this->belongsTo(Receivable::class);
    }
}
