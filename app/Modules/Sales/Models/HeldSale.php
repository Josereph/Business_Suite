<?php

namespace App\Modules\Sales\Models;

use App\Core\Tenancy\TenantRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Venta en espera: solo guarda el carrito. No afecta inventario, caja ni
 * saldos; al retomarla, el servidor vuelve a calcular todo.
 */
class HeldSale extends TenantRecord
{
    protected function casts(): array
    {
        return ['payload' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
