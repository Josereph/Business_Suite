<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Core\Tenancy\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Branches\Models\Branch;
use App\Modules\Catalog\Support\LineInput;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Purchasing\Models\Purchase;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Services\PurchaseService;
use App\Modules\Treasury\Models\PaymentMethod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Órdenes de compra, compras recibidas y devoluciones a proveedores. */
class PurchaseController extends Controller
{
    public function __construct(
        private readonly PurchaseService $purchases,
        private readonly CompanyContext $context,
    ) {}

    // ---------------------------------------------------------------- Órdenes

    public function orders(Request $request): View
    {
        $allowed = $this->context->allowedBranchIds();

        return view('purchasing.orders.index', [
            'orders' => PurchaseOrder::query()->with(['supplier', 'branch', 'user'])
                ->when($allowed !== null, fn ($q) => $q->whereIn('branch_id', $allowed))
                ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
                ->latest('id')->paginate(30)->withQueryString(),
        ]);
    }

    public function createOrder(): View
    {
        return view('purchasing.orders.form', ['suppliers' => Supplier::query()->where('status', 'active')->orderBy('name')->get()]);
    }

    public function storeOrder(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'supplier' => ['required', 'string', 'size:26'],
            'expected_date' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $supplier = Supplier::query()->where('ulid', $data['supplier'])->firstOrFail();
        $lines = array_map(fn ($l) => ['product_id' => $l['product_id'], 'quantity' => $l['quantity'], 'unit_cost' => (string) ($l['unit_cost'] ?? '0')], LineInput::read($request, ['unit_cost']));
        $order = $this->purchases->createOrder($this->currentBranch(), $supplier, $lines, $data['expected_date'] ?? null, $data['notes'] ?? null);

        return redirect()->route('purchase-orders.show', $order)->with('status', 'Orden de compra creada.');
    }

    public function showOrder(PurchaseOrder $order, Request $request): View
    {
        abort_unless($this->context->canAccessBranch($order->branch_id), 404);

        return view('purchasing.orders.show', [
            'order' => $order->load(['lines.product.unit', 'supplier', 'branch', 'user']),
            'company' => $this->context->company(),
            'print' => $request->boolean('imprimir'),
            'receipts' => Purchase::query()->where('purchase_order_id', $order->id)->latest('id')->get(),
        ]);
    }

    public function cancelOrder(Request $request, PurchaseOrder $order): RedirectResponse
    {
        abort_unless($this->context->canAccessBranch($order->branch_id), 404);
        $this->purchases->cancelOrder($order, (string) $request->validate(['reason' => ['required', 'string', 'max:500']])['reason']);

        return redirect()->route('purchase-orders.show', $order)->with('status', 'Orden cancelada.');
    }

    // ---------------------------------------------------------------- Compras

    public function index(Request $request): View
    {
        $allowed = $this->context->allowedBranchIds();

        return view('purchasing.purchases.index', [
            'purchases' => Purchase::query()->with(['supplier', 'branch', 'user'])
                ->when($allowed !== null, fn ($q) => $q->whereIn('branch_id', $allowed))
                ->when($request->query('q'), fn ($q, $t) => $q->where(fn ($w) => $w->where('supplier_document', (string) $t)->orWhereIn('supplier_id', Supplier::query()->where('name', 'like', '%'.addcslashes((string) $t, '%_\\').'%')->select('id'))))
                ->latest('id')->paginate(30)->withQueryString(),
        ]);
    }

    public function create(Request $request): View
    {
        $order = $request->query('orden') !== null
            ? PurchaseOrder::query()->with(['lines.product.unit', 'supplier'])->where('ulid', (string) $request->query('orden'))->whereIn('status', [PurchaseOrder::OPEN, PurchaseOrder::PARTIAL])->first()
            : null;

        return view('purchasing.purchases.form', [
            'order' => $order,
            'suppliers' => Supplier::query()->where('status', 'active')->orderBy('name')->get(),
            'methods' => PaymentMethod::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'idempotency' => (string) Str::uuid(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'supplier' => ['required', 'string', 'size:26'],
            'order' => ['nullable', 'string', 'size:26'],
            'supplier_document' => ['nullable', 'string', 'max:40'],
            'supplier_document_date' => ['nullable', 'date_format:Y-m-d'],
            'condition' => ['required', 'in:cash,credit'],
            'payment_method' => ['nullable', 'required_if:condition,cash', 'string', 'size:26'],
            'extra_costs' => ['nullable', 'string', 'max:20'],
            'notes' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'size:36'],
        ]);

        $supplier = Supplier::query()->where('ulid', $data['supplier'])->firstOrFail();
        $order = ! empty($data['order']) ? PurchaseOrder::query()->where('ulid', $data['order'])->firstOrFail() : null;
        $method = ! empty($data['payment_method']) ? PaymentMethod::query()->where('ulid', $data['payment_method'])->firstOrFail() : null;
        $orderLines = $order?->lines()->pluck('id', 'product_id') ?? collect();

        $lines = array_map(fn ($l) => [
            'product_id' => $l['product_id'], 'quantity' => $l['quantity'], 'unit_cost' => (string) ($l['unit_cost'] ?? '0'),
            'purchase_order_line_id' => $order !== null ? ($orderLines[$l['product_id']] ?? null) : null,
        ], LineInput::read($request, ['unit_cost']));

        $purchase = $this->purchases->receive($this->currentBranch(), $supplier, [
            'supplier_document' => $data['supplier_document'] ?? null,
            'supplier_document_date' => $data['supplier_document_date'] ?? null,
            'condition' => $data['condition'],
            'payment_method' => $method,
            'extra_costs' => $data['extra_costs'] ?? '0',
            'notes' => $data['notes'] ?? null,
            'idempotency_key' => $data['idempotency_key'],
            'purchase_order' => $order,
        ], $lines);

        return redirect()->route('purchases.show', $purchase)->with('status', 'Compra registrada: el inventario y el costo promedio se actualizaron.');
    }

    public function show(Purchase $purchase, Request $request): View
    {
        abort_unless($this->context->canAccessBranch($purchase->branch_id), 404);

        return view('purchasing.purchases.show', [
            'purchase' => $purchase->load(['lines.product.unit', 'supplier', 'branch', 'user', 'payable', 'purchaseOrder', 'paymentMethod', 'returns.lines.product']),
            'canSeeCosts' => (bool) $request->user()?->can('catalog.costs'),
        ]);
    }

    public function storeReturn(Request $request, Purchase $purchase): RedirectResponse
    {
        abort_unless($this->context->canAccessBranch($purchase->branch_id), 404);
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'quantities' => ['required', 'array'],
            'quantities.*' => ['nullable', 'string', 'max:20'],
        ]);
        $return = $this->purchases->returnToSupplier($purchase, array_map('strval', array_filter($data['quantities'], fn ($v) => $v !== null && $v !== '')), $data['reason']);

        return redirect()->route('purchases.show', $purchase)->with('status', "Devolución a proveedor #{$return->number} registrada.");
    }

    private function currentBranch(): Branch
    {
        return Branch::query()->findOrFail($this->context->currentBranchId());
    }
}
