<?php

namespace App\Modules\Catalog\Models;

use App\Core\Tenancy\TenantRecord;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Presentación comercial (p. ej. "Caja x 12"): se vende con su propio
 * precio y código de barras, y descuenta `factor` unidades base del inventario.
 */
class Presentation extends TenantRecord
{
    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
