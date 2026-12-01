<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Core\Tenancy\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Tax;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Catalog\Services\CatalogSetupService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Categorías, marcas, unidades e impuestos. */
class CatalogSetupController extends Controller
{
    public function __construct(private readonly CatalogSetupService $service) {}

    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), ['category', 'brand', 'unit', 'tax'], true) ? (string) $request->query('tab') : 'category';

        return view('catalog.setup', [
            'tab' => $tab,
            'categories' => Category::query()->with('parent')->orderBy('status')->orderBy('name')->get(),
            'brands' => Brand::query()->orderBy('status')->orderBy('name')->get(),
            'units' => Unit::query()->orderBy('status')->orderBy('name')->get(),
            'taxes' => Tax::query()->orderByDesc('is_default')->orderBy('code')->get(),
            'taxHistory' => DB::table('tax_rate_history')->join('taxes', 'taxes.id', '=', 'tax_rate_history.tax_id')
                ->leftJoin('users', 'users.id', '=', 'tax_rate_history.changed_by_user_id')
                ->where('tax_rate_history.company_id', app(CompanyContext::class)->companyId())
                ->orderByDesc('tax_rate_history.id')->limit(20)
                ->get(['taxes.code', 'tax_rate_history.old_rate', 'tax_rate_history.new_rate', 'tax_rate_history.created_at', 'users.name as user_name']),
        ]);
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        $this->service->save($type, $this->validated($request, $type));

        return redirect()->route('catalog.setup', ['tab' => $type])->with('status', 'Registro creado.');
    }

    public function update(Request $request, string $type, string $ulid): RedirectResponse
    {
        $model = $this->find($type, $ulid);

        if ($request->boolean('toggle')) {
            $this->service->toggle($type, $model);
        } else {
            $this->service->save($type, $this->validated($request, $type), $model);
        }

        return redirect()->route('catalog.setup', ['tab' => $type])->with('status', 'Registro actualizado.');
    }

    public function saveTax(Request $request, ?string $ulid = null): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9_-]+$/'],
            'name' => ['required', 'string', 'max:80'],
            'rate_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'is_default' => ['boolean'],
        ]);
        $data['is_default'] = $request->boolean('is_default');
        $data['rate_percent'] = (string) $data['rate_percent'];

        $tax = $ulid !== null ? Tax::query()->where('ulid', $ulid)->firstOrFail() : null;
        $this->service->saveTax($data, $tax);

        return redirect()->route('catalog.setup', ['tab' => 'tax'])->with('status', 'Impuesto guardado. Los documentos ya emitidos conservan la tasa con la que se emitieron.');
    }

    private function find(string $type, string $ulid): Model
    {
        $class = CatalogSetupService::TYPES[$type] ?? abort(404);

        /** @var Model */
        return $class::query()->where('ulid', $ulid)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, string $type): array
    {
        abort_unless(array_key_exists($type, CatalogSetupService::TYPES), 404);

        $data = $request->validate(match ($type) {
            'unit' => ['code' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z0-9]+$/'], 'name' => ['required', 'string', 'max:60'], 'allows_decimals' => ['boolean']],
            'category' => ['name' => ['required', 'string', 'max:120'], 'parent' => ['nullable', 'string', 'size:26']],
            default => ['name' => ['required', 'string', 'max:120']],
        });

        if ($type === 'unit') {
            $data['allows_decimals'] = $request->boolean('allows_decimals');
        }

        if ($type === 'category') {
            $data['parent_id'] = ! empty($data['parent']) ? (Category::query()->where('ulid', $data['parent'])->value('id') ?? abort(422)) : null;
        }

        return $data;
    }
}
