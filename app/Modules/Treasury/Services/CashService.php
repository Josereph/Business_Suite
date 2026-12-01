<?php

namespace App\Modules\Treasury\Services;

use App\Core\Audit\AuditLogger;
use App\Core\Documents\DocumentNumberer;
use App\Core\Entitlements\EntitlementService;
use App\Core\Money\Dec;
use App\Core\Support\BusinessDate;
use App\Core\Support\UserFacingException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Branches\Models\PointOfSale;
use App\Modules\Treasury\Models\CashSession;
use App\Modules\Treasury\Models\FinancialMovement;
use App\Modules\Treasury\Models\PaymentMethod;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Turnos de caja: apertura con fondo, ingresos y retiros de efectivo,
 * arqueo y cierre. Efectivo esperado = fondo + entradas de efectivo −
 * salidas de efectivo del turno.
 */
class CashService
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly DocumentNumberer $numberer,
        private readonly MoneyLedger $ledger,
        private readonly AuditLogger $audit,
        private readonly EntitlementService $entitlements,
    ) {}

    /** Turno abierto del usuario en la sucursal de trabajo. */
    public function currentFor(int $userId): ?CashSession
    {
        $branchId = $this->context->currentBranchId();

        return $branchId === null ? null : CashSession::query()
            ->where('branch_id', $branchId)->where('status', CashSession::OPEN)->where('opened_by', $userId)
            ->latest('id')->first();
    }

    public function open(PointOfSale $pos, string $openingAmount): CashSession
    {
        $this->entitlements->assertOperative();

        if ($pos->status !== PointOfSale::ACTIVE || ! $this->context->canAccessBranch($pos->branch_id)) {
            throw new UserFacingException('Punto de venta no disponible.', 404);
        }

        $amount = Dec::parse($openingAmount, Dec::MONEY);

        if ($amount === null || Dec::of($amount)->isNegative()) {
            throw new UserFacingException('El fondo inicial debe ser un importe mayor o igual a cero.');
        }

        $current = $this->currentFor((int) Auth::id());

        if ($current !== null && $current->branch_id === $pos->branch_id) {
            throw new UserFacingException('Ya tienes un turno abierto en esta sucursal. Ciérralo antes de abrir otro.');
        }

        try {
            return DB::transaction(function () use ($pos, $amount): CashSession {
                $session = new CashSession;
                $session->forceFill([
                    'branch_id' => $pos->branch_id,
                    'point_of_sale_id' => $pos->id,
                    'number' => $this->numberer->next($pos->branch_id, 'cash_session'),
                    'status' => CashSession::OPEN,
                    'open_marker' => 1,
                    'opened_by' => Auth::id(),
                    'opened_at' => now(),
                    'opening_amount' => $amount,
                    'business_date' => BusinessDate::today(),
                ])->save();

                $this->audit->record('cash.opened', $session, null, ['pos' => $pos->code, 'opening_amount' => $amount]);

                return $session;
            });
        } catch (UniqueConstraintViolationException) {
            throw new UserFacingException('Esta caja ya tiene un turno abierto.', 409);
        }
    }

    /** Ingreso o retiro manual de efectivo (con motivo). */
    public function cashMovement(CashSession $session, string $direction, string $amount, string $description): FinancialMovement
    {
        $this->assertOpen($session);
        $value = Dec::parse($amount, Dec::MONEY);

        if ($value === null || Dec::of($value)->isNegativeOrZero()) {
            throw new UserFacingException('El importe debe ser mayor que cero.');
        }

        return DB::transaction(function () use ($session, $direction, $value, $description): FinancialMovement {
            /** @var CashSession $locked */
            $locked = CashSession::query()->lockForUpdate()->findOrFail($session->id);
            $this->assertOpen($locked);

            if ($direction === FinancialMovement::OUT && Dec::cmp($value, $this->expectedCash($locked)) > 0) {
                throw new UserFacingException('No puedes retirar más efectivo del que hay en la caja ('.Dec::format($this->expectedCash($locked)).').');
            }

            $seq = (int) FinancialMovement::query()->where('source_type', 'cash_session')->where('source_id', $locked->id)->max('seq') + 1;
            $movement = $this->ledger->record(
                $locked->branch_id, $locked->id, $this->cashMethod(), $direction,
                $direction === FinancialMovement::IN ? 'cash_in' : 'cash_out', $value, 'cash_session', $locked->id, $seq, $description,
            );

            $this->audit->record($direction === FinancialMovement::IN ? 'cash.in' : 'cash.out', $locked, null, ['amount' => $value], $description);

            return $movement;
        });
    }

    public function expectedCash(CashSession $session): string
    {
        $cashIds = PaymentMethod::query()->where('kind', PaymentMethod::CASH)->pluck('id');

        $in = FinancialMovement::query()->where('cash_session_id', $session->id)->whereIn('payment_method_id', $cashIds)->where('direction', 'in')->sum('amount');
        $out = FinancialMovement::query()->where('cash_session_id', $session->id)->whereIn('payment_method_id', $cashIds)->where('direction', 'out')->sum('amount');

        return Dec::money(Dec::of((string) $session->opening_amount)->plus((string) $in)->minus((string) $out));
    }

    /**
     * Resumen del turno por método y tipo de movimiento.
     *
     * @return array{by_method: list<array{name: string, kind: string, in: string, out: string}>, by_kind: list<array{kind: string, direction: string, amount: string, count: int}>, expected_cash: string}
     */
    public function summary(CashSession $session): array
    {
        $byMethod = DB::table('financial_movements')
            ->join('payment_methods', 'payment_methods.id', '=', 'financial_movements.payment_method_id')
            ->where('financial_movements.company_id', $session->company_id)
            ->where('financial_movements.cash_session_id', $session->id)
            ->groupBy('payment_methods.id', 'payment_methods.name', 'payment_methods.kind')
            ->orderBy('payment_methods.name')
            ->selectRaw("payment_methods.name, payment_methods.kind, SUM(CASE WHEN direction='in' THEN amount ELSE 0 END) AS total_in, SUM(CASE WHEN direction='out' THEN amount ELSE 0 END) AS total_out")
            ->get()->map(fn ($r) => ['name' => (string) $r->name, 'kind' => (string) $r->kind, 'in' => Dec::money($r->total_in), 'out' => Dec::money($r->total_out)])->all();

        $byKind = DB::table('financial_movements')
            ->where('company_id', $session->company_id)->where('cash_session_id', $session->id)
            ->groupBy('kind', 'direction')->orderBy('kind')
            ->selectRaw('kind, direction, SUM(amount) AS total, COUNT(*) AS n')
            ->get()->map(fn ($r) => ['kind' => (string) $r->kind, 'direction' => (string) $r->direction, 'amount' => Dec::money($r->total), 'count' => (int) $r->n])->all();

        return ['by_method' => $byMethod, 'by_kind' => $byKind, 'expected_cash' => $this->expectedCash($session)];
    }

    public function close(CashSession $session, string $counted, ?string $notes): CashSession
    {
        $value = Dec::parse($counted, Dec::MONEY);

        if ($value === null || Dec::of($value)->isNegative()) {
            throw new UserFacingException('Indica el efectivo contado (mayor o igual a cero).');
        }

        return DB::transaction(function () use ($session, $value, $notes): CashSession {
            /** @var CashSession $locked */
            $locked = CashSession::query()->lockForUpdate()->findOrFail($session->id);
            $this->assertOpen($locked);

            $expected = $this->expectedCash($locked);
            $difference = Dec::money(Dec::of($value)->minus($expected));

            if (! Dec::isZero($difference) && trim((string) $notes) === '') {
                throw new UserFacingException('Hay una diferencia de '.Dec::format($difference).'. Explica el motivo para cerrar la caja.');
            }

            $locked->forceFill([
                'status' => CashSession::CLOSED,
                'open_marker' => null,
                'closed_by' => Auth::id(),
                'closed_at' => now(),
                'expected_cash' => $expected,
                'counted_cash' => $value,
                'difference' => $difference,
                'closing_notes' => $notes,
            ])->save();

            $this->audit->record('cash.closed', $locked, null, ['expected' => $expected, 'counted' => $value, 'difference' => $difference], $notes);

            return $locked;
        });
    }

    public function cashMethod(): PaymentMethod
    {
        return PaymentMethod::query()->where('kind', PaymentMethod::CASH)->where('is_active', true)->orderBy('sort_order')->first()
            ?? throw new UserFacingException('No hay un método de pago en efectivo activo.');
    }

    private function assertOpen(CashSession $session): void
    {
        if (! $session->isOpen()) {
            throw new UserFacingException('El turno de caja está cerrado.', 409);
        }
    }
}
