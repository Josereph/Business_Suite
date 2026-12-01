<?php

namespace App\Modules\Catalog\Models;

use App\Core\Tenancy\TenantRecord;
use App\Modules\Inventory\Models\StockBalance;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Producto o servicio. Los servicios no generan movimientos de inventario.
 */
class Product extends TenantRecord
{
    public const PRODUCT = 'product';

    public const SERVICE = 'service';

    public const TAXED = 'taxed';

    public const EXEMPT = 'exempt';

    public const NON_SUBJECT = 'nonsubject';

    public const TREATMENTS = [self::TAXED => 'Gravado', self::EXEMPT => 'Exento', self::NON_SUBJECT => 'No sujeto'];

    protected function casts(): array
    {
        return ['track_stock' => 'boolean', 'allow_discount' => 'boolean'];
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** ¿Afecta el inventario? Solo productos con control de existencias. */
    public function isStockable(): bool
    {
        return $this->type === self::PRODUCT && $this->track_stock;
    }

    /** Tasa aplicable como fracción ("0.1300"); 0 si es exento o no sujeto. */
    public function effectiveTaxRate(): string
    {
        if ($this->tax_treatment !== self::TAXED || $this->tax_id === null) {
            return '0';
        }

        return (string) ($this->tax->rate ?? '0');
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /** @return BelongsTo<Tax, $this> */
    public function tax(): BelongsTo
    {
        return $this->belongsTo(Tax::class);
    }

    /** @return HasMany<Presentation, $this> */
    public function presentations(): HasMany
    {
        return $this->hasMany(Presentation::class);
    }

    /** @return HasMany<StockBalance, $this> */
    public function balances(): HasMany
    {
        return $this->hasMany(StockBalance::class);
    }
}
