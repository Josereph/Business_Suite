<?php

namespace App\Modules\Reports\Services;

use App\Core\Money\Dec;
use App\Core\Support\BusinessDate;
use App\Core\Tenancy\CompanyContext;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Indicadores y reportes. Todas las consultas filtran por la empresa del
 * contexto y por las sucursales autorizadas; las fechas son fechas
 * comerciales (zona horaria de la empresa). Fórmulas en docs/formulas.md.
 *
 * Ventas = suma de `sales.total` de ventas completadas (no anuladas).
 * Devoluciones se informan aparte (no se restan de "ventas brutas").
 * Ventas netas = ventas − devoluciones.
 * Costo de ventas = Σ sale_items.cost_total − Σ costo de lo devuelto en buen estado.
 * Utilidad bruta = ventas netas sin IVA − costo de ventas. No es utilidad neta (no resta gastos).
 */
class ReportService
{
    public function __construct(private readonly CompanyContext $context) {}

    /**
     * @return array{count: int, total: string, subtotal: string, tax: string, discount: string, cost: string, returns: string, returns_base: string, returns_cost: string, net: string, gross_profit: string, margin: string|null, average_ticket: string}
     */
    public function salesSummary(string $from, string $to, ?int $branchId = null): array
    {
        $sales = $this->sales($from, $to, $branchId)
            ->selectRaw('COUNT(*) AS n, COALESCE(SUM(total),0) AS total, COALESCE(SUM(subtotal),0) AS subtotal, COALESCE(SUM(tax_total),0) AS tax, COALESCE(SUM(discount_total),0) AS discount, COALESCE(SUM(cost_total),0) AS cost')
            ->first();

        $returns = $this->scoped('sale_returns', 'sr', $branchId)
            ->whereBetween('sr.business_date', [$from, $to])
            ->join('sale_return_items as sri', 'sri.sale_return_id', '=', 'sr.id')
            ->selectRaw("COALESCE(SUM(sri.total),0) AS total, COALESCE(SUM(sri.base),0) AS base, COALESCE(SUM(CASE WHEN sri.`condition` = 'good' THEN sri.quantity * sri.unit_cost ELSE 0 END),0) AS cost")
            ->first();

        $count = (int) ($sales->n ?? 0);
        $total = Dec::of((string) ($sales->total ?? '0'));
        $netBase = Dec::of((string) ($sales->subtotal ?? '0'))->minus((string) ($returns->base ?? '0'));
        $cost = Dec::of((string) ($sales->cost ?? '0'))->minus((string) ($returns->cost ?? '0'));
        $profit = $netBase->minus($cost);

        return [
            'count' => $count,
            'total' => Dec::money($total),
            'subtotal' => Dec::money((string) ($sales->subtotal ?? '0')),
            'tax' => Dec::money((string) ($sales->tax ?? '0')),
            'discount' => Dec::money((string) ($sales->discount ?? '0')),
            'cost' => Dec::money($cost),
            'returns' => Dec::money((string) ($returns->total ?? '0')),
            'returns_base' => Dec::money((string) ($returns->base ?? '0')),
            'returns_cost' => Dec::money((string) ($returns->cost ?? '0')),
            'net' => Dec::money($total->minus((string) ($returns->total ?? '0'))),
            'gross_profit' => Dec::money($profit),
            'margin' => $netBase->isPositive() ? Dec::round($profit->multipliedBy(100)->dividedBy($netBase, 2, RoundingMode::HalfUp), 1) : null,
            'average_ticket' => $count > 0 ? Dec::money($total->dividedBy($count, 2, RoundingMode::HalfUp)) : '0.00',
        ];
    }

    /** @return Collection<int, \stdClass> ventas por día comercial */
    public function salesByDay(string $from, string $to, ?int $branchId = null): Collection
    {
        return $this->sales($from, $to, $branchId)->groupBy('business_date')->orderBy('business_date')
            ->selectRaw('business_date AS day, COUNT(*) AS n, SUM(total) AS total')->get();
    }

    /** @return Collection<int, \stdClass> */
    public function topProducts(string $from, string $to, ?int $branchId = null, int $limit = 10, string $order = 'total'): Collection
    {
        return $this->sales($from, $to, $branchId, 's')
            ->join('sale_items as si', 'si.sale_id', '=', 's.id')
            ->join('products as p', 'p.id', '=', 'si.product_id')
            ->groupBy('p.id', 'p.sku', 'p.name')
            ->selectRaw('p.sku, p.name, SUM(si.base_quantity) AS quantity, SUM(si.total) AS total, SUM(si.base) AS base, SUM(si.cost_total) AS cost')
            ->orderByDesc($order === 'quantity' ? 'quantity' : 'total')->limit($limit)->get();
    }

    /** @return Collection<int, \stdClass> */
    public function byCategory(string $from, string $to, ?int $branchId = null): Collection
    {
        return $this->sales($from, $to, $branchId, 's')
            ->join('sale_items as si', 'si.sale_id', '=', 's.id')
            ->join('products as p', 'p.id', '=', 'si.product_id')
            ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->groupBy('c.id', 'c.name')
            ->selectRaw("COALESCE(c.name, 'Sin categoría') AS name, SUM(si.total) AS total, SUM(si.base) AS base, SUM(si.cost_total) AS cost, COUNT(DISTINCT s.id) AS n")
            ->orderByDesc('total')->get();
    }

    /** @return Collection<int, \stdClass> */
    public function byUser(string $from, string $to, ?int $branchId = null): Collection
    {
        return $this->sales($from, $to, $branchId, 's')->join('users as u', 'u.id', '=', 's.user_id')
            ->groupBy('u.id', 'u.name')->selectRaw('u.name, COUNT(*) AS n, SUM(s.total) AS total')->orderByDesc('total')->get();
    }

    /** @return Collection<int, \stdClass> */
    public function byCustomer(string $from, string $to, ?int $branchId = null, int $limit = 20): Collection
    {
        return $this->sales($from, $to, $branchId, 's')
            ->groupBy('s.customer_id', 's.customer_name')
            ->selectRaw("COALESCE(s.customer_name, 'Consumidor final') AS name, COUNT(*) AS n, SUM(s.total) AS total")
            ->orderByDesc('total')->limit($limit)->get();
    }

    /** @return Collection<int, \stdClass> */
    public function byBranch(string $from, string $to): Collection
    {
        return $this->sales($from, $to, null, 's')->join('branches as b', 'b.id', '=', 's.branch_id')
            ->groupBy('b.id', 'b.code', 'b.name')->selectRaw('b.code, b.name, COUNT(*) AS n, SUM(s.total) AS total')->orderBy('b.code')->get();
    }

    /**
     * Cobrado por método de pago (neto: ingresos de ventas − egresos por anulación).
     *
     * @return Collection<int, \stdClass>
     */
    public function byPaymentMethod(string $from, string $to, ?int $branchId = null): Collection
    {
        return $this->scoped('financial_movements', 'fm', $branchId)
            ->join('payment_methods as pm', 'pm.id', '=', 'fm.payment_method_id')
            ->whereBetween('fm.business_date', [$from, $to])
            ->whereIn('fm.kind', ['sale', 'sale_void'])
            ->groupBy('pm.id', 'pm.name')
            ->selectRaw("pm.name, SUM(CASE WHEN fm.direction = 'in' THEN fm.amount ELSE -fm.amount END) AS total")
            ->orderByDesc('total')->get();
    }

    /**
     * Flujo de caja operativo: entradas y salidas de dinero por concepto.
     *
     * @return Collection<int, \stdClass>
     */
    public function cashFlow(string $from, string $to, ?int $branchId = null): Collection
    {
        return $this->scoped('financial_movements', 'fm', $branchId)
            ->whereBetween('fm.business_date', [$from, $to])
            ->groupBy('fm.kind', 'fm.direction')
            ->selectRaw('fm.kind, fm.direction, SUM(fm.amount) AS total, COUNT(*) AS n')
            ->orderBy('fm.direction')->orderByDesc('total')->get();
    }

    /** @return Collection<int, \stdClass> */
    public function expensesByCategory(string $from, string $to, ?int $branchId = null): Collection
    {
        return $this->scoped('expenses', 'e', $branchId)
            ->join('expense_categories as ec', 'ec.id', '=', 'e.expense_category_id')
            ->where('e.status', 'confirmed')->whereBetween('e.business_date', [$from, $to])
            ->groupBy('ec.id', 'ec.name')->selectRaw('ec.name, SUM(e.amount) AS total, COUNT(*) AS n')->orderByDesc('total')->get();
    }

    public function expensesTotal(string $from, string $to, ?int $branchId = null): string
    {
        return Dec::money((string) $this->scoped('expenses', 'e', $branchId)->where('e.status', 'confirmed')->whereBetween('e.business_date', [$from, $to])->sum('e.amount'));
    }

    /** @return array{quantity: string, value: string, products: int} valorización al costo promedio */
    public function inventoryValuation(?int $branchId = null): array
    {
        $row = $this->scoped('stock_balances', 'sb', $branchId)
            ->selectRaw('COALESCE(SUM(sb.quantity),0) AS q, COALESCE(SUM(sb.quantity * sb.avg_cost),0) AS v, SUM(CASE WHEN sb.quantity > 0 THEN 1 ELSE 0 END) AS n')->first();

        return ['quantity' => Dec::qty((string) ($row->q ?? '0')), 'value' => Dec::money((string) ($row->v ?? '0')), 'products' => (int) ($row->n ?? 0)];
    }

    /** @return Collection<int, \stdClass> productos en o bajo su existencia mínima */
    public function lowStock(?int $branchId = null, int $limit = 10): Collection
    {
        $branchId ??= $this->context->currentBranchId();

        return DB::table('products as p')
            ->leftJoin('stock_balances as sb', fn ($j) => $j->on('sb.product_id', '=', 'p.id')->where('sb.branch_id', $branchId))
            ->where('p.company_id', $this->context->companyId())
            ->where('p.status', 'active')->where('p.type', 'product')->where('p.track_stock', true)->whereNotNull('p.min_stock')
            ->whereRaw('COALESCE(sb.quantity,0) <= p.min_stock')
            ->selectRaw('p.ulid, p.sku, p.name, p.min_stock, COALESCE(sb.quantity,0) AS quantity')
            ->orderByRaw('COALESCE(sb.quantity,0) - p.min_stock')->limit($limit)->get();
    }

    /** @return array{open: string, overdue: string, count: int} */
    public function receivablesSnapshot(): array
    {
        $today = BusinessDate::today();
        $base = DB::table('receivables')->where('company_id', $this->context->companyId())->where('status', 'open');

        return [
            'open' => Dec::money((string) (clone $base)->sum('balance')),
            'overdue' => Dec::money((string) (clone $base)->where('due_date', '<', $today)->sum('balance')),
            'count' => (clone $base)->count(),
        ];
    }

    /** @return array{open: string, overdue: string, count: int} */
    public function payablesSnapshot(): array
    {
        $today = BusinessDate::today();
        $base = DB::table('payables')->where('company_id', $this->context->companyId())->where('status', 'open');

        return [
            'open' => Dec::money((string) (clone $base)->sum('balance')),
            'overdue' => Dec::money((string) (clone $base)->where('due_date', '<', $today)->sum('balance')),
            'count' => (clone $base)->count(),
        ];
    }

    /** Ventas completadas del período, filtradas por empresa y sucursales autorizadas. */
    private function sales(string $from, string $to, ?int $branchId, string $alias = 'sales'): Builder
    {
        return $this->scoped('sales', $alias, $branchId)
            ->where("{$alias}.status", 'completed')
            ->whereBetween("{$alias}.business_date", [$from, $to]);
    }

    /**
     * Constructor de consultas que EXIGE la empresa (Fase 0 §5 "SQL de reportes")
     * y aplica el filtro de sucursales autorizadas.
     */
    private function scoped(string $table, string $alias, ?int $branchId): Builder
    {
        $query = DB::table("{$table} as {$alias}")->where("{$alias}.company_id", $this->context->companyId());
        $allowed = $this->context->allowedBranchIds();

        if ($branchId !== null) {
            abort_unless($this->context->canAccessBranch($branchId), 404);
            $query->where("{$alias}.branch_id", $branchId);
        } elseif ($allowed !== null) {
            $query->whereIn("{$alias}.branch_id", $allowed);
        }

        return $query;
    }
}
