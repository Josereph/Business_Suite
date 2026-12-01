<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Core\Tenancy\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SalePayment;
use App\Modules\Sales\Models\SaleReturn;
use App\Modules\Sales\Services\SaleCorrectionService;
use App\Modules\Treasury\Models\PaymentMethod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SaleController extends Controller
{
    public function __construct(
        private readonly SaleCorrectionService $corrections,
        private readonly CompanyContext $context,
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:60'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'status' => ['nullable', 'in:completed,voided'],
            'method' => ['nullable', 'string', 'size:26'],
        ]);
        $allowed = $this->context->allowedBranchIds();

        $query = Sale::query()->with(['user', 'branch'])
            ->when($allowed !== null, fn ($q) => $q->whereIn('branch_id', $allowed))
            ->when($filters['q'] ?? null, fn ($q, $term) => ctype_digit((string) $term)
                ? $q->where('number', (int) $term)
                : $q->where('customer_name', 'like', '%'.addcslashes((string) $term, '%_\\').'%'))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->where('business_date', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->where('business_date', '<=', $d))
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['method'] ?? null, fn ($q, $m) => $q->whereIn('id', SalePayment::query()
                ->whereIn('payment_method_id', PaymentMethod::query()->where('ulid', $m)->select('id'))->select('sale_id')));

        $summary = (clone $query)->setEagerLoads([])->where('status', 'completed')->selectRaw('COUNT(*) AS n, COALESCE(SUM(total),0) AS total')->first();

        return view('sales.index', [
            'sales' => $query->latest('id')->paginate(30)->withQueryString(),
            'filters' => $filters,
            'summary' => $summary,
            'methods' => PaymentMethod::query()->orderBy('sort_order')->get(),
        ]);
    }

    public function show(Sale $sale, Request $request): View
    {
        abort_unless($this->context->canAccessBranch($sale->branch_id), 404);
        $sale->load(['items', 'payments.paymentMethod', 'user', 'branch', 'pointOfSale', 'customer', 'receivable', 'returns.items', 'returns.user']);

        return view('sales.show', [
            'sale' => $sale,
            'canSeeCosts' => (bool) $request->user()?->can('catalog.costs'),
        ]);
    }

    /** Comprobante interno imprimible (58/80 mm o carta). */
    public function ticket(Sale $sale, Request $request): View
    {
        abort_unless($this->context->canAccessBranch($sale->branch_id), 404);

        return view('sales.ticket', [
            'sale' => $sale->load(['items', 'payments.paymentMethod', 'user', 'branch', 'pointOfSale']),
            'company' => $this->context->company(),
            'width' => in_array($request->query('ancho'), ['58', '80', 'carta'], true) ? (string) $request->query('ancho') : '80',
            'autoprint' => $request->boolean('imprimir'),
        ]);
    }

    public function void(Request $request, Sale $sale): RedirectResponse
    {
        abort_unless($this->context->canAccessBranch($sale->branch_id), 404);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->corrections->void($sale, $data['reason']);

        return redirect()->route('sales.show', $sale)->with('status', 'Venta anulada. Inventario y dinero fueron compensados.');
    }

    public function storeReturn(Request $request, Sale $sale): RedirectResponse
    {
        abort_unless($this->context->canAccessBranch($sale->branch_id), 404);
        $data = $request->validate([
            'refund_type' => ['required', 'in:cash,credit'],
            'reason' => ['required', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'size:36'],
            'items' => ['required', 'array'],
            'items.*.quantity' => ['nullable', 'string', 'max:20'],
            'items.*.condition' => ['nullable', 'in:good,damaged'],
        ]);

        $lines = [];
        foreach ($data['items'] as $itemId => $item) {
            if (($item['quantity'] ?? '') !== '' && ($item['quantity'] ?? '0') !== '0') {
                $lines[] = ['sale_item_id' => (int) $itemId, 'quantity' => (string) $item['quantity'], 'condition' => $item['condition'] ?? 'good'];
            }
        }

        $return = $this->corrections->returnItems($sale, $lines, $data['refund_type'], $data['reason'], $data['idempotency_key']);

        return redirect()->route('sales.show', $sale)->with('status', "Devolución #{$return->number} registrada por $".$return->total.'.');
    }

    public function returns(): View
    {
        $allowed = $this->context->allowedBranchIds();

        return view('sales.returns', [
            'returns' => SaleReturn::query()->with(['sale', 'user'])
                ->when($allowed !== null, fn ($q) => $q->whereIn('branch_id', $allowed))
                ->latest('id')->paginate(30),
            'idempotency' => (string) Str::uuid(),
        ]);
    }
}
