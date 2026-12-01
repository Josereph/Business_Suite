<?php

namespace App\Modules\Receivables\Services;

use App\Core\Audit\AuditLogger;
use App\Core\Documents\DocumentNumberer;
use App\Core\Entitlements\EntitlementService;
use App\Core\Money\Dec;
use App\Core\Support\BusinessDate;
use App\Core\Support\UserFacingException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Parties\Models\Customer;
use App\Modules\Receivables\Models\CustomerPayment;
use App\Modules\Receivables\Models\PaymentAllocation;
use App\Modules\Receivables\Models\Receivable;
use App\Modules\Treasury\Models\PaymentMethod;
use App\Modules\Treasury\Services\CashService;
use App\Modules\Treasury\Services\MoneyLedger;
use Brick\Math\BigDecimal;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Cobros a clientes. El importe se aplica a los saldos indicados o, si no
 * se indican, a los más antiguos primero. Lo que sobra queda como anticipo
 * (saldo a favor). Un saldo nunca baja de cero ni supera su monto original.
 */
class CollectionService
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly MoneyLedger $ledger,
        private readonly CashService $cash,
        private readonly DocumentNumberer $numberer,
        private readonly AuditLogger $audit,
        private readonly EntitlementService $entitlements,
    ) {}

    /**
     * @param  list<int>  $receivableIds  saldos a pagar en ese orden (vacío = más antiguos primero)
     */
    public function collect(Customer $customer, PaymentMethod $method, string $amount, array $receivableIds, ?string $reference, ?string $notes, string $idempotencyKey): CustomerPayment
    {
        $this->entitlements->assertOperative();
        $value = Dec::parse($amount, Dec::MONEY);

        if ($value === null || Dec::of($value)->isNegativeOrZero()) {
            throw new UserFacingException('El importe del cobro debe ser mayor que cero.');
        }

        if (($existing = CustomerPayment::query()->where('idempotency_key', $idempotencyKey)->first()) !== null) {
            return $existing;
        }

        if ($method->requires_reference && trim((string) $reference) === '') {
            throw new UserFacingException("Indica la referencia del pago con {$method->name}.");
        }

        $session = $this->cash->currentFor((int) Auth::id());

        if ($method->isCash() && $session === null) {
            throw new UserFacingException('Para cobrar en efectivo abre tu turno de caja.', 409);
        }

        $branchId = $session->branch_id ?? $this->context->currentBranchId() ?? throw new UserFacingException('Selecciona una sucursal de trabajo.');

        try {
            return DB::transaction(function () use ($customer, $method, $value, $receivableIds, $reference, $notes, $idempotencyKey, $session, $branchId): CustomerPayment {
                $query = Receivable::query()->where('customer_id', $customer->id)->where('status', Receivable::OPEN)->lockForUpdate();
                $open = $receivableIds !== []
                    ? $query->whereIn('id', $receivableIds)->get()->sortBy(fn (Receivable $r) => array_search($r->id, $receivableIds, true))->values()
                    : $query->orderBy('due_date')->orderBy('id')->get();

                if ($receivableIds !== [] && $open->count() !== count(array_unique($receivableIds))) {
                    throw new UserFacingException('Hay saldos seleccionados que no existen o ya están pagados.', 409);
                }

                $payment = new CustomerPayment;
                $payment->forceFill([
                    'branch_id' => $branchId,
                    'customer_id' => $customer->id,
                    'number' => $this->numberer->next($branchId, 'customer_payment'),
                    'cash_session_id' => $session?->id,
                    'payment_method_id' => $method->id,
                    'amount' => $value,
                    'unapplied_amount' => '0',
                    'reference' => $reference,
                    'notes' => $notes,
                    'idempotency_key' => $idempotencyKey,
                    'user_id' => Auth::id(),
                    'business_date' => BusinessDate::today(),
                ])->save();

                $remaining = Dec::of($value);
                $applied = [];

                foreach ($open as $receivable) {
                    if ($remaining->isZero()) {
                        break;
                    }

                    $balance = Dec::of((string) $receivable->balance);
                    $apply = $remaining->isGreaterThan($balance) ? $balance : $remaining;
                    $newBalance = $balance->minus($apply);

                    $receivable->forceFill(['balance' => Dec::money($newBalance), 'status' => $newBalance->isZero() ? Receivable::PAID : Receivable::OPEN])->save();

                    $allocation = new PaymentAllocation;
                    $allocation->forceFill(['customer_payment_id' => $payment->id, 'receivable_id' => $receivable->id, 'amount' => Dec::money($apply)])->save();

                    $applied[] = ['receivable' => $receivable->id, 'amount' => Dec::money($apply)];
                    $remaining = $remaining->minus($apply);
                }

                $payment->forceFill(['unapplied_amount' => Dec::money($remaining)])->save();

                $this->ledger->record($branchId, $session?->id, $method, 'in', 'collection', $value, 'customer_payment', $payment->id, 1, "Cobro #{$payment->number} a {$customer->name}");
                $this->audit->record('receivable.collected', $payment, null, ['customer' => $customer->id, 'amount' => $value, 'applied' => $applied, 'advance' => Dec::money($remaining)]);

                return $payment;
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            return CustomerPayment::query()->where('idempotency_key', $idempotencyKey)->firstOrFail();
        }
    }

    /**
     * Antigüedad de saldos del cliente o de toda la empresa.
     *
     * @return array{current: string, d1_30: string, d31_60: string, d61_90: string, over_90: string, total: string}
     */
    public function aging(?Customer $customer = null): array
    {
        $today = BusinessDate::today();
        $buckets = ['current' => BigDecimal::zero(), 'd1_30' => BigDecimal::zero(), 'd31_60' => BigDecimal::zero(), 'd61_90' => BigDecimal::zero(), 'over_90' => BigDecimal::zero()];

        $rows = Receivable::query()->where('status', Receivable::OPEN)
            ->when($customer, fn ($q) => $q->where('customer_id', $customer?->id))
            ->selectRaw('DATEDIFF(?, due_date) AS days, balance', [$today])->get();

        foreach ($rows as $row) {
            $days = (int) $row->getAttribute('days');
            $key = match (true) {
                $days <= 0 => 'current', $days <= 30 => 'd1_30', $days <= 60 => 'd31_60', $days <= 90 => 'd61_90', default => 'over_90',
            };
            $buckets[$key] = $buckets[$key]->plus((string) $row->balance);
        }

        $result = array_map(fn (BigDecimal $v) => Dec::money($v), $buckets);
        $result['total'] = Dec::money(Dec::sum($buckets));

        return $result;
    }
}
