<?php

namespace App\Modules\Treasury\Models;

use App\Core\Tenancy\TenantRecord;

/**
 * Método de pago (efectivo, tarjeta, transferencia…). Solo el efectivo
 * afecta el arqueo de la caja.
 */
class PaymentMethod extends TenantRecord
{
    public const CASH = 'cash';

    public const KINDS = ['cash' => 'Efectivo', 'card' => 'Tarjeta', 'transfer' => 'Transferencia', 'other' => 'Otro'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'requires_reference' => 'boolean'];
    }

    public function isCash(): bool
    {
        return $this->kind === self::CASH;
    }
}
