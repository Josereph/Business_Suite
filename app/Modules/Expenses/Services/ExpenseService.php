<?php

namespace App\Modules\Expenses\Services;

use App\Core\Audit\AuditLogger;
use App\Core\Documents\DocumentNumberer;
use App\Core\Entitlements\EntitlementService;
use App\Core\Money\Dec;
use App\Core\Support\BusinessDate;
use App\Core\Support\UserFacingException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Treasury\Models\CashSession;
use App\Modules\Treasury\Models\PaymentMethod;
use App\Modules\Treasury\Services\CashService;
use App\Modules\Treasury\Services\MoneyLedger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Gastos operativos. Un gasto pagado desde la caja genera exactamente un
 * movimiento de dinero enlazado (restricción única por origen). Se anula
 * con un movimiento compensatorio, nunca editando.
 */
class ExpenseService
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly MoneyLedger $ledger,
        private readonly CashService $cash,
        private readonly DocumentNumberer $numberer,
        private readonly AuditLogger $audit,
        private readonly EntitlementService $entitlements,
    ) {}

    public function register(ExpenseCategory $category, PaymentMethod $method, string $amount, string $description, ?string $documentNumber, ?Supplier $supplier, string $idempotencyKey): Expense
    {
        $this->entitlements->assertOperative();
        $value = Dec::parse($amount, Dec::MONEY);

        if ($value === null || Dec::of($value)->isNegativeOrZero()) {
            throw new UserFacingException('El importe del gasto debe ser mayor que cero.');
        }

        if (($existing = Expense::query()->where('idempotency_key', $idempotencyKey)->first()) !== null) {
            return $existing;
        }

        $session = $this->cash->currentFor((int) Auth::id());

        if ($method->isCash() && $session === null) {
            throw new UserFacingException('Para pagar en efectivo abre tu turno de caja.', 409);
        }

        $branchId = $session->branch_id ?? $this->context->currentBranchId() ?? throw new UserFacingException('Selecciona una sucursal de trabajo.');

        try {
            return DB::transaction(function () use ($category, $method, $value, $description, $documentNumber, $supplier, $idempotencyKey, $session, $branchId): Expense {
                if ($method->isCash() && $session !== null) {
                    CashSession::query()->lockForUpdate()->findOrFail($session->id);

                    if (Dec::cmp($value, $this->cash->expectedCash($session)) > 0) {
                        throw new UserFacingException('No hay suficiente efectivo en la caja para este gasto.');
                    }
                }

                $expense = new Expense;
                $expense->forceFill([
                    'branch_id' => $branchId, 'expense_category_id' => $category->id, 'supplier_id' => $supplier?->id,
                    'number' => $this->numberer->next($branchId, 'expense'), 'description' => $description,
                    'document_number' => $documentNumber, 'amount' => $value, 'payment_method_id' => $method->id,
                    'cash_session_id' => $session?->id, 'status' => Expense::CONFIRMED, 'idempotency_key' => $idempotencyKey,
                    'user_id' => Auth::id(), 'business_date' => BusinessDate::today(),
                ])->save();

                $this->ledger->record($branchId, $session?->id, $method, 'out', 'expense', $value, 'expense', $expense->id, 1, $description);
                $this->audit->record('expense.registered', $expense, null, ['category' => $category->name, 'amount' => $value]);

                return $expense;
            });
        } catch (UniqueConstraintViolationException $e) {
            return Expense::query()->where('idempotency_key', $idempotencyKey)->firstOrFail();
        }
    }

    public function void(Expense $expense, string $reason): void
    {
        DB::transaction(function () use ($expense, $reason): void {
            /** @var Expense $locked */
            $locked = Expense::query()->with('paymentMethod')->lockForUpdate()->findOrFail($expense->id);

            if ($locked->status !== Expense::CONFIRMED) {
                throw new UserFacingException('El gasto ya está anulado.', 409);
            }

            $session = $locked->paymentMethod->isCash() ? $this->cash->currentFor((int) Auth::id()) : null;

            if ($locked->paymentMethod->isCash() && $session === null) {
                throw new UserFacingException('Para anular un gasto pagado en efectivo abre tu turno de caja (el dinero regresa a la caja).', 409);
            }

            $this->ledger->record($locked->branch_id, $session?->id, $locked->paymentMethod, 'in', 'expense_void', (string) $locked->amount, 'expense', $locked->id, 1, 'Anulación: '.$reason);
            $locked->forceFill(['status' => Expense::VOIDED, 'void_reason' => $reason])->save();
            $this->audit->record('expense.voided', $locked, ['status' => Expense::CONFIRMED], ['status' => Expense::VOIDED], $reason);
        });
    }
}
