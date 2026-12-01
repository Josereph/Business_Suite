<?php

namespace App\Modules\Inventory\Models;

use App\Core\Tenancy\TenantModel;
use App\Models\User;
use App\Modules\Branches\Models\Branch;
use App\Modules\Catalog\Models\Product;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kardex inmutable. quantity > 0 entrada; < 0 salida.
 */
class StockMovement extends TenantModel
{
    public const UPDATED_AT = null;

    public const TYPES = [
        'purchase' => 'Compra',
        'sale' => 'Venta',
        'sale_void' => 'Anulación de venta',
        'customer_return' => 'Devolución de cliente',
        'supplier_return' => 'Devolución a proveedor',
        'adjustment_in' => 'Ajuste de entrada',
        'adjustment_out' => 'Ajuste de salida',
        'waste' => 'Merma',
        'count' => 'Conteo físico',
        'transfer_out' => 'Transferencia (salida)',
        'transfer_in' => 'Transferencia (entrada)',
    ];

    protected function casts(): array
    {
        return ['business_date' => 'date', 'created_at' => 'datetime'];
    }

    public static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('El kardex no se modifica.'));
        static::deleting(fn () => throw new \LogicException('El kardex no se borra.'));
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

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

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
