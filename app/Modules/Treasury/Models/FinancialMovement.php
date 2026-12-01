<?php

namespace App\Modules\Treasury\Models;

use App\Core\Tenancy\TenantModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Libro único de dinero. Inmutable: lo confirmado se corrige con
 * movimientos compensatorios, nunca editando.
 */
class FinancialMovement extends TenantModel
{
    public const UPDATED_AT = null;

    public const IN = 'in';

    public const OUT = 'out';

    public const KINDS = [
        'sale' => 'Venta',
        'sale_void' => 'Anulación de venta',
        'refund' => 'Reembolso por devolución',
        'collection' => 'Cobro a cliente',
        'supplier_payment' => 'Pago a proveedor',
        'purchase' => 'Compra de contado',
        'expense' => 'Gasto',
        'expense_void' => 'Anulación de gasto',
        'cash_in' => 'Ingreso de efectivo',
        'cash_out' => 'Retiro de efectivo',
    ];

    protected function casts(): array
    {
        return ['business_date' => 'date', 'created_at' => 'datetime'];
    }

    public static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Los movimientos de dinero no se modifican.'));
        static::deleting(fn () => throw new \LogicException('Los movimientos de dinero no se borran.'));
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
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
