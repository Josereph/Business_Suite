<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Core\Tenancy\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Catalog\Http\Requests\ProductRequest;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Presentation;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Tax;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Catalog\Services\ProductService;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function __construct(private readonly ProductService $service) {}

    public function index(Request $request, CompanyContext $context): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'size:26'],
            'type' => ['nullable', 'in:product,service'],
            'status' => ['nullable', 'in:active,archived'],
            'stock' => ['nullable', 'in:low,out'],
        ]);
        $branchId = $context->currentBranchId();

        $products = Product::query()
            ->with(['category', 'unit', 'tax'])
            ->where('status', $filters['status'] ?? 'active')
            ->when($filters['q'] ?? null, function ($q, $term) {
                $like = '%'.addcslashes((string) $term, '%_\\').'%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('sku', 'like', $like)->orWhere('barcode', (string) $term));
            })
            ->when($filters['category'] ?? null, fn ($q, $ulid) => $q->whereIn('category_id', Category::query()->where('ulid', $ulid)->select('id')))
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when(($filters['stock'] ?? null) !== null && $branchId !== null, function ($q) use ($filters, $branchId) {
                $q->where('track_stock', true)->leftJoin('stock_balances as sb', fn ($j) => $j->on('sb.product_id', '=', 'products.id')->where('sb.branch_id', $branchId));
                $filters['stock'] === 'out'
                    ? $q->whereRaw('COALESCE(sb.quantity, 0) <= 0')
                    : $q->whereNotNull('products.min_stock')->whereRaw('COALESCE(sb.quantity, 0) <= products.min_stock');
            })
            ->select('products.*')
            ->orderBy('products.name')
            ->paginate(30)->withQueryString();

        $stock = $branchId === null ? collect() : StockBalance::query()->where('branch_id', $branchId)
            ->whereIn('product_id', $products->pluck('id'))->pluck('quantity', 'product_id');

        return view('catalog.products.index', [
            'products' => $products,
            'stock' => $stock,
            'filters' => $filters,
            'categories' => Category::query()->where('status', 'active')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('catalog.products.form', ['product' => new Product(['type' => 'product', 'tax_treatment' => 'taxed', 'track_stock' => true, 'allow_discount' => true])] + $this->options());
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        $product = $this->service->create($request->payload());

        return redirect()->route('products.show', $product)->with('status', 'Producto creado.');
    }

    public function show(Product $product, Request $request): View
    {
        $product->load(['category', 'brand', 'unit', 'tax', 'presentations' => fn ($q) => $q->orderBy('status')->orderBy('factor')]);
        $canSeeCosts = (bool) $request->user()?->can('catalog.costs');

        return view('catalog.products.show', [
            'product' => $product,
            'canSeeCosts' => $canSeeCosts,
            'balances' => StockBalance::query()->with('branch')->where('product_id', $product->id)->get(),
            'movements' => StockMovement::query()->with(['branch', 'user'])->where('product_id', $product->id)->latest('id')->limit(15)->get(),
            'prices' => DB::table('price_history')->leftJoin('users', 'users.id', '=', 'price_history.changed_by_user_id')
                ->leftJoin('presentations', 'presentations.id', '=', 'price_history.presentation_id')
                ->where('price_history.company_id', $product->company_id)->where('price_history.product_id', $product->id)
                ->orderByDesc('price_history.id')->limit(15)
                ->get(['price_history.*', 'users.name as user_name', 'presentations.name as presentation_name']),
        ]);
    }

    public function edit(Product $product): View
    {
        return view('catalog.products.form', ['product' => $product] + $this->options());
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        $this->service->update($product, $request->payload(), (bool) $request->user()?->can('catalog.prices'));

        return redirect()->route('products.show', $product)->with('status', 'Producto actualizado.');
    }

    public function archive(Product $product): RedirectResponse
    {
        $this->service->setStatus($product, $product->status === 'active' ? 'archived' : 'active');

        return redirect()->route('products.show', $product)->with('status', $product->status === 'active' ? 'Producto reactivado.' : 'Producto archivado.');
    }

    public function storePresentation(Request $request, Product $product): RedirectResponse
    {
        $this->service->savePresentation($product, $this->presentationData($request), null, (bool) $request->user()?->can('catalog.prices'));

        return redirect()->route('products.show', $product)->with('status', 'Presentación agregada.');
    }

    public function updatePresentation(Request $request, Presentation $presentation): RedirectResponse
    {
        $product = $presentation->product()->firstOrFail();

        if ($request->boolean('archive')) {
            $this->service->archivePresentation($presentation);
        } else {
            $this->service->savePresentation($product, $this->presentationData($request), $presentation, (bool) $request->user()?->can('catalog.prices'));
        }

        return redirect()->route('products.show', $product)->with('status', 'Presentación actualizada.');
    }

    /**
     * Buscador para el POS y los formularios de documentos: por código de
     * barras (exacto, incluye presentaciones), SKU o nombre. JSON.
     */
    public function search(Request $request, CompanyContext $context): JsonResponse
    {
        $term = trim((string) $request->query('q'));
        $branchId = $context->currentBranchId();

        if ($term === '') {
            return response()->json(['data' => []]);
        }

        $presentation = Presentation::query()->with('product.unit')->where('barcode', $term)->where('status', 'active')->first();
        $like = '%'.addcslashes($term, '%_\\').'%';

        $products = Product::query()->with(['unit', 'presentations' => fn ($q) => $q->where('status', 'active')])
            ->where('status', 'active')
            ->when($request->boolean('stockable'), fn ($q) => $q->where('type', 'product')->where('track_stock', true))
            ->where(fn ($q) => $q->where('barcode', $term)->orWhere('sku', $term)->orWhere('name', 'like', $like)->orWhere('sku', 'like', $like))
            ->orderByRaw('CASE WHEN barcode = ? OR sku = ? THEN 0 ELSE 1 END', [$term, $term])
            ->orderBy('name')->limit(12)->get();

        $stock = $branchId === null ? collect() : StockBalance::query()->where('branch_id', $branchId)
            ->whereIn('product_id', $products->pluck('id')->push($presentation?->product_id))->pluck('quantity', 'product_id');
        $canSeeCosts = (bool) $request->user()?->can('catalog.costs');

        $map = fn (Product $p) => [
            'ulid' => $p->ulid, 'sku' => $p->sku, 'barcode' => $p->barcode, 'name' => $p->name, 'price' => (string) $p->price,
            'unit' => $p->unit->code, 'decimals' => $p->unit->allows_decimals, 'stockable' => $p->isStockable(),
            'stock' => $p->isStockable() ? (string) ($stock[$p->id] ?? '0.0000') : null,
            'cost' => $canSeeCosts ? (string) $p->reference_cost : null,
            'presentations' => $p->presentations->map(fn (Presentation $pr) => ['ulid' => $pr->ulid, 'name' => $pr->name, 'factor' => (string) $pr->factor, 'price' => (string) $pr->price])->values(),
        ];

        $data = $products->map($map)->values()->all();

        if ($presentation !== null) {
            array_unshift($data, $map($presentation->product) + ['presentation' => ['ulid' => $presentation->ulid, 'name' => $presentation->name, 'factor' => (string) $presentation->factor, 'price' => (string) $presentation->price]]);
        }

        return response()->json(['data' => $data]);
    }

    /** @return array<string, mixed> */
    private function options(): array
    {
        return [
            'categories' => Category::query()->where('status', 'active')->orderBy('name')->get(),
            'brands' => Brand::query()->where('status', 'active')->orderBy('name')->get(),
            'units' => Unit::query()->where('status', 'active')->orderBy('name')->get(),
            'taxes' => Tax::query()->where('status', 'active')->orderByDesc('is_default')->get(),
        ];
    }

    /** @return array{name: string, factor: string, barcode?: string|null, price: string} */
    private function presentationData(Request $request): array
    {
        /** @var array{name: string, factor: string, barcode?: string|null, price: string} */
        return $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'factor' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'barcode' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9\-\.]+$/'],
            'price' => ['required', 'numeric', 'min:0', 'max:999999999'],
        ]);
    }
}
