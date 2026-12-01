<?php

namespace App\Modules\Catalog\Models;

use App\Core\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Base de las líneas de documento que referencian un producto
 * (ajustes, transferencias, conteos, ventas, compras, devoluciones…).
 */
abstract class ProductLine extends TenantModel
{
    public $timestamps = false;

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
