<?php

namespace App\Modules\Payables\Services;

use App\Core\Audit\AuditLogger;
use App\Core\Documents\DocumentNumberer;
use App\Core\Entitlements\EntitlementService;
use App\Core\Money\Dec;
use App\Core\Support\BusinessDate;
use App\Core\Support\UserFacingException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payables\Models\Payable;
use App\Modules\Payables\Models\SupplierPayment;
use App\Modules\Payables\Models\SupplierPaymentAllocation;
use App\Modules\Treasury\Models\PaymentMethod;
use App\Modules\Treasury\Services\CashService;
use App\Modules\Treasury\Services\MoneyLedger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Pagos a proveedores: se aplican a las cuentas por pagar indicadas o a las
 * más antiguas. No se puede pagar más que el saldo pendiente seleccionado.
 */
class SupplierPaymentService
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly MoneyLedger $ledger,
        private readonly CashService $cash,
        private readonly DocumentNumberer $numberer,
        private readonly AuditLogger $audit,
        private readonly EntitlementService $entitlements,
    ) {}

    /** @param list<int> $payableIds */
    public function pay(Supplier $supplier, PaymentMethod $method, string $amount, array $payableIds, ?string $reference, ?string $notes, string $idempotencyKey): SupplierPayment
    {
        $this->entitlements->assertOperative();
        $value = Dec::parse($amount, Dec::MONEY);

        if ($value === null || Dec::of($value)->isNegativeOrZero()) {
            throw new UserFacingException('El importe del pago debe ser mayor que cero.');
        }

        if (($existing = SupplierPayment::query()->where('idempotency_key', $idempotencyKey)->first()) !== null) {
            return $existing;
        }

        $session = $this->cash->currentFor((int) Auth::id());

        if ($method->isCash() && $session === null) {
            throw new UserFacingException('Para pagar en efectivo abre tu turno de caja.', 409);
        }

        $branchId = $session->branch_id ?? $this->context->currentBranchId() ?? throw new UserFacingException('Selecciona una sucursal de trabajo.');

        try {
            return DB::transaction(function () use ($supplier, $method, $value, $payableIds, $reference, $notes, $idempotencyKey, $session, $branchId): SupplierPayment {
                $query = Payable::query()->where('supplier_id', $supplier->id)->where('status', Payable::OPEN)->lockForUpdate();
                $open = $payableIds !== [] ? $query->whereIn('id', $payableIds)->orderBy('due_date')->get() : $query->orderBy('due_date')->orderBy('id')->get();
                $pending = Dec::sum($open->pluck('balance')->all());

                if (Dec::of($value)->isGreaterThan($pending)) {
                    throw new UserFacingException('El pago ('.Dec::format($value).') supera el saldo pendiente seleccionado ('.Dec::format($pending).').');
                }

                if ($method->isCash() && $session !== null && Dec::cmp($value, $this->cash->expectedCash($session)) > 0) {
                    throw new UserFacingException('No hay suficiente efectivo en la caja para este pago.');
                }

                $payment = new SupplierPayment;
                $payment->forceFill([
                    'branch_id' => $branchId, 'supplier_id' => $supplier->id,
                    'number' => $this->numberer->next($branchId, 'supplier_payment'),
                    'cash_session_id' => $session?->id, 'payment_method_id' => $method->id, 'amount' => $value,
                    'reference' => $reference, 'notes' => $notes, 'idempotency_key' => $idempotencyKey,
                    'user_id' => Auth::id(), 'business_date' => BusinessDate::today(),
                ])->save();

                $remaining = Dec::of($value);
                foreach ($open as $payable) {
                    if ($remaining->isZero()) {
                        break;
                    }

                    $balance = Dec::of((string) $payable->balance);
                    $apply = $remaining->isGreaterThan($balance) ? $balance : $remaining;
                    $newBalance = $balance->minus($apply);
                    $payable->forceFill(['balance' => Dec::money($newBalance), 'status' => $newBalance->isZero() ? Payable::PAID : Payable::OPEN])->save();

                    $allocation = new SupplierPaymentAllocation;
                    $allocation->forceFill(['supplier_payment_id' => $payment->id, 'payable_id' => $payable->id, 'amount' => Dec::money($apply)])->save();
                    $remaining = $remaining->minus($apply);
                }

                $this->ledger->record($branchId, $session?->id, $method, 'out', 'supplier_payment', $value, 'supplier_payment', $payment->id, 1, "Pago #{$payment->number} a {$supplier->name}");
                $this->audit->record('payable.paid', $payment, null, ['supplier' => $supplier->id, 'amount' => $value]);

                return $payment;
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            return SupplierPayment::query()->where('idempotency_key', $idempotencyKey)->firstOrFail();
        }
    }
}
