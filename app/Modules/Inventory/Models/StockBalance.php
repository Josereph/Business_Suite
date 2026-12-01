<?php

namespace App\Modules\Inventory\Models;

use App\Core\Tenancy\TenantModel;
use App\Modules\Branches\Models\Branch;
use App\Modules\Catalog\Models\Product;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Existencia y costo promedio por empresa, sucursal y producto. Dato
 * derivado del kardex: solo InventoryService lo modifica, en la misma
 * transacción que el movimiento, con la fila bloqueada.
 */
class StockBalance extends TenantModel
{
    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
