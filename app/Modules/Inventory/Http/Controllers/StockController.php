<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Core\Money\Dec;
use App\Core\Tenancy\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Branches\Models\Branch;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Existencias por sucursal, valorización y kardex. */
class StockController extends Controller
{
    public function index(Request $request, CompanyContext $context): View
    {
        $filters = $request->validate([
            'branch' => ['nullable', 'string', 'size:26'],
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'size:26'],
            'level' => ['nullable', 'in:low,out,over'],
        ]);
        $branch = $this->branch($filters['branch'] ?? null, $context);
        $canSeeCosts = (bool) $request->user()?->can('catalog.costs');

        $query = Product::query()
            ->where('products.status', 'active')->where('products.type', 'product')->where('products.track_stock', true)
            ->leftJoin('stock_balances as sb', fn ($j) => $j->on('sb.product_id', '=', 'products.id')->where('sb.branch_id', $branch->id))
            ->leftJoin('units', 'units.id', '=', 'products.unit_id')
            ->when($filters['q'] ?? null, function ($q, $term) {
                $like = '%'.addcslashes((string) $term, '%_\\').'%';
                $q->where(fn ($w) => $w->where('products.name', 'like', $like)->orWhere('products.sku', 'like', $like)->orWhere('products.barcode', (string) $term));
            })
            ->when($filters['category'] ?? null, fn ($q, $ulid) => $q->whereIn('products.category_id', Category::query()->where('ulid', $ulid)->select('id')))
            ->when(($filters['level'] ?? null) === 'out', fn ($q) => $q->whereRaw('COALESCE(sb.quantity,0) <= 0'))
            ->when(($filters['level'] ?? null) === 'low', fn ($q) => $q->whereNotNull('products.min_stock')->whereRaw('COALESCE(sb.quantity,0) <= products.min_stock'))
            ->when(($filters['level'] ?? null) === 'over', fn ($q) => $q->whereNotNull('products.max_stock')->whereRaw('COALESCE(sb.quantity,0) > products.max_stock'));

        $totals = (clone $query)->selectRaw('COUNT(*) AS n, COALESCE(SUM(sb.quantity * sb.avg_cost),0) AS value')->first();

        $rows = $query->select([
            'products.ulid', 'products.sku', 'products.name', 'products.min_stock', 'products.max_stock', 'products.price',
            'units.code as unit', DB::raw('COALESCE(sb.quantity,0) AS quantity'), DB::raw('COALESCE(sb.avg_cost,0) AS avg_cost'),
        ])->orderBy('products.name')->paginate(50)->withQueryString();

        return view('inventory.stock', [
            'rows' => $rows,
            'branch' => $branch,
            'branches' => $this->branches($context),
            'filters' => $filters,
            'canSeeCosts' => $canSeeCosts,
            'totalValue' => $canSeeCosts ? Dec::money((string) ($totals?->getAttribute('value') ?? '0')) : null,
            'categories' => Category::query()->where('status', 'active')->orderBy('name')->get(),
        ]);
    }

    public function kardex(Request $request, Product $product, CompanyContext $context): View
    {
        $filters = $request->validate([
            'branch' => ['nullable', 'string', 'size:26'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $branch = $this->branch($filters['branch'] ?? null, $context);

        $movements = StockMovement::query()->with('user')
            ->where('product_id', $product->id)->where('branch_id', $branch->id)
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->where('business_date', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->where('business_date', '<=', $d))
            ->orderByDesc('id')->paginate(50)->withQueryString();

        return view('inventory.kardex', [
            'product' => $product->load('unit'),
            'branch' => $branch,
            'branches' => $this->branches($context),
            'movements' => $movements,
            'filters' => $filters,
            'canSeeCosts' => (bool) $request->user()?->can('catalog.costs'),
        ]);
    }

    private function branch(?string $ulid, CompanyContext $context): Branch
    {
        $branch = $ulid !== null
            ? Branch::query()->where('ulid', $ulid)->first()
            : Branch::query()->find($context->currentBranchId());

        abort_if($branch === null || ! $context->canAccessBranch($branch->id), 404);

        return $branch;
    }

    /** @return Collection<int, Branch> */
    private function branches(CompanyContext $context): Collection
    {
        $allowed = $context->allowedBranchIds();

        return Branch::query()->where('status', 'active')->when($allowed !== null, fn ($q) => $q->whereIn('id', $allowed))->orderBy('code')->get();
    }
}
