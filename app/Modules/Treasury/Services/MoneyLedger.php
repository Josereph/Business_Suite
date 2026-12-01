<?php

namespace App\Modules\Treasury\Services;

use App\Core\Money\Dec;
use App\Core\Support\BusinessDate;
use App\Core\Support\UserFacingException;
use App\Modules\Treasury\Models\FinancialMovement;
use App\Modules\Treasury\Models\PaymentMethod;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Único punto para registrar dinero que entra o sale (Fase 0 §4, "libro
 * único de dinero"). Cada movimiento identifica su documento de origen; la
 * restricción única impide registrar dos veces el mismo cobro o pago.
 */
class MoneyLedger
{
    public function record(
        int $branchId,
        ?int $cashSessionId,
        PaymentMethod $method,
        string $direction,
        string $kind,
        string $amount,
        string $sourceType,
        int $sourceId,
        int $seq = 1,
        ?string $description = null,
    ): FinancialMovement {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Los movimientos de dinero se registran dentro de la transacción del documento.');
        }

        if (Dec::of($amount)->isNegativeOrZero()) {
            throw new LogicException('Un movimiento de dinero debe tener importe positivo.');
        }

        if ($method->isCash() && $cashSessionId === null) {
            throw new UserFacingException('Para mover efectivo necesitas un turno de caja abierto.');
        }

        $movement = new FinancialMovement;
        $movement->forceFill([
            'branch_id' => $branchId,
            // Solo el efectivo se cuadra en el arqueo; los demás métodos quedan
            // asociados al turno como referencia si existe.
            'cash_session_id' => $cashSessionId,
            'payment_method_id' => $method->id,
            'direction' => $direction,
            'kind' => $kind,
            'amount' => Dec::money($amount),
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'seq' => $seq,
            'description' => $description,
            'user_id' => Auth::id(),
            'business_date' => BusinessDate::today(),
        ]);

        try {
            $movement->save();
        } catch (UniqueConstraintViolationException) {
            throw new UserFacingException('Este movimiento de dinero ya estaba registrado.', 409);
        }

        return $movement;
    }
}
