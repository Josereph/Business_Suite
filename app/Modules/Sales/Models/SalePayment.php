<?php

namespace App\Modules\Sales\Models;

use App\Core\Tenancy\TenantModel;
use App\Modules\Treasury\Models\PaymentMethod;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalePayment extends TenantModel
{
    public $timestamps = false;

    /** @return BelongsTo<PaymentMethod, $this> */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }
}
