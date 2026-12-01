<?php

namespace App\Modules\Reports\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Support\BusinessDate;
use App\Core\Tenancy\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Branches\Models\Branch;
use App\Modules\Catalog\Services\ProductImportService;
use App\Modules\Receivables\Services\CollectionService;
use App\Modules\Reports\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Reportes con filtros de período y sucursal, y exportación CSV. */
class ReportController extends Controller
{
    public const REPORTS = [
        'ventas' => 'Ventas',
        'productos' => 'Productos más vendidos',
        'categorias' => 'Ventas por categoría',
        'vendedores' => 'Ventas por usuario',
        'clientes' => 'Ventas por cliente',
        'metodos' => 'Cobros por método de pago',
        'flujo' => 'Flujo de caja operativo',
        'gastos' => 'Gastos por categoría',
        'inventario' => 'Inventario y valorización',
        'cobrar' => 'Antigüedad de cuentas por cobrar',
    ];

    public function __construct(
        private readonly ReportService $reports,
        private readonly CompanyContext $context,
    ) {}

    public function show(Request $request, string $report = 'ventas'): View
    {
        abort_unless(array_key_exists($report, self::REPORTS), 404);
        [$from, $to, $branch] = $this->filters($request);

        return view('reports.show', [
            'report' => $report,
            'reports' => self::REPORTS,
            'from' => $from,
            'to' => $to,
            'branch' => $branch,
            'branches' => $this->branches(),
            'data' => $this->data($report, $from, $to, $branch?->id),
            'canSeeCosts' => (bool) $request->user()?->can('catalog.costs'),
        ]);
    }

    public function export(Request $request, string $report, AuditLogger $audit): StreamedResponse
    {
        abort_unless(array_key_exists($report, self::REPORTS), 404);
        [$from, $to, $branch] = $this->filters($request);
        $data = $this->data($report, $from, $to, $branch?->id);
        $rows = $this->rows($report, $data, (bool) $request->user()?->can('catalog.costs'));

        $audit->record('report.exported', null, null, ['report' => $report, 'from' => $from, 'to' => $to, 'branch' => $branch?->code, 'rows' => count($rows) - 1]);

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                // Celdas neutralizadas contra inyección de fórmulas (=, +, -, @).
                fputcsv($out, array_map(fn ($v) => ProductImportService::safeCell((string) $v), $row), ',', '"', '');
            }
            fclose($out);
        }, "reporte-{$report}-{$from}-{$to}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{0: string, 1: string, 2: Branch|null} */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'branch' => ['nullable', 'string', 'size:26'],
        ]);
        $today = BusinessDate::now();
        $branch = ! empty($data['branch']) ? Branch::query()->where('ulid', $data['branch'])->firstOrFail() : null;
        abort_if($branch !== null && ! $this->context->canAccessBranch($branch->id), 404);

        return [$data['from'] ?? $today->copy()->startOfMonth()->toDateString(), $data['to'] ?? $today->toDateString(), $branch];
    }

    private function data(string $report, string $from, string $to, ?int $branchId): mixed
    {
        return match ($report) {
            'ventas' => ['summary' => $this->reports->salesSummary($from, $to, $branchId), 'days' => $this->reports->salesByDay($from, $to, $branchId), 'branches' => $branchId === null ? $this->reports->byBranch($from, $to) : collect()],
            'productos' => $this->reports->topProducts($from, $to, $branchId, 100),
            'categorias' => $this->reports->byCategory($from, $to, $branchId),
            'vendedores' => $this->reports->byUser($from, $to, $branchId),
            'clientes' => $this->reports->byCustomer($from, $to, $branchId, 100),
            'metodos' => $this->reports->byPaymentMethod($from, $to, $branchId),
            'flujo' => $this->reports->cashFlow($from, $to, $branchId),
            'gastos' => $this->reports->expensesByCategory($from, $to, $branchId),
            'inventario' => ['valuation' => $this->reports->inventoryValuation($branchId), 'low' => $this->reports->lowStock($branchId, 100)],
            'cobrar' => app(CollectionService::class)->aging(),
            default => abort(404),
        };
    }

    /** @return list<list<string|int|float|null>> */
    private function rows(string $report, mixed $data, bool $costs): array
    {
        $map = fn (Collection $c, array $header, callable $f) => array_merge([$header], $c->map($f)->values()->all());

        return match ($report) {
            'ventas' => $map($data['days'], ['Fecha', 'Ventas', 'Total'], fn ($r) => [$r->day, $r->n, $r->total]),
            'productos' => $map($data, $costs ? ['SKU', 'Producto', 'Cantidad', 'Total', 'Base', 'Costo'] : ['SKU', 'Producto', 'Cantidad', 'Total'],
                fn ($r) => $costs ? [$r->sku, $r->name, $r->quantity, $r->total, $r->base, $r->cost] : [$r->sku, $r->name, $r->quantity, $r->total]),
            'categorias' => $map($data, ['Categoría', 'Ventas', 'Total'], fn ($r) => [$r->name, $r->n, $r->total]),
            'vendedores' => $map($data, ['Usuario', 'Ventas', 'Total'], fn ($r) => [$r->name, $r->n, $r->total]),
            'clientes' => $map($data, ['Cliente', 'Ventas', 'Total'], fn ($r) => [$r->name, $r->n, $r->total]),
            'metodos' => $map($data, ['Método', 'Total neto'], fn ($r) => [$r->name, $r->total]),
            'flujo' => $map($data, ['Concepto', 'Sentido', 'Movimientos', 'Total'], fn ($r) => [$r->kind, $r->direction === 'in' ? 'Entrada' : 'Salida', $r->n, $r->total]),
            'gastos' => $map($data, ['Categoría', 'Gastos', 'Total'], fn ($r) => [$r->name, $r->n, $r->total]),
            'inventario' => $map($data['low'], ['SKU', 'Producto', 'Existencia', 'Mínimo'], fn ($r) => [$r->sku, $r->name, $r->quantity, $r->min_stock]),
            'cobrar' => [['Tramo', 'Saldo'], ['Al día', $data['current']], ['1-30 días', $data['d1_30']], ['31-60 días', $data['d31_60']], ['61-90 días', $data['d61_90']], ['Más de 90 días', $data['over_90']], ['Total', $data['total']]],
            default => [],
        };
    }

    /** @return Collection<int, Branch> */
    private function branches(): Collection
    {
        $allowed = $this->context->allowedBranchIds();

        return Branch::query()->where('status', 'active')->when($allowed !== null, fn ($q) => $q->whereIn('id', $allowed))->orderBy('code')->get();
    }
}
