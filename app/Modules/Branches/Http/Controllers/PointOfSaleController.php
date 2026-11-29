<?php

namespace App\Modules\Branches\Http\Controllers;

use App\Core\Tenancy\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Branches\Models\Branch;
use App\Modules\Branches\Models\PointOfSale;
use App\Modules\Branches\Services\BranchService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PointOfSaleController extends Controller
{
    public function __construct(
        private readonly BranchService $service,
        private readonly CompanyContext $context,
    ) {}

    public function store(Request $request, Branch $branch): RedirectResponse
    {
        abort_unless($this->context->canAccessBranch($branch->id), 404);
        $this->service->createPointOfSale($branch, $this->validated($request));

        return redirect()->route('branches.show', $branch)->with('status', 'Punto de venta creado.');
    }

    public function update(Request $request, PointOfSale $pointOfSale): RedirectResponse
    {
        abort_unless($this->context->canAccessBranch($pointOfSale->branch_id), 404);
        $this->service->updatePointOfSale($pointOfSale, $this->validated($request));

        return redirect()->route('branches.show', $pointOfSale->loadMissing('branch')->branch)->with('status', 'Punto de venta actualizado.');
    }

    public function archive(Request $request, PointOfSale $pointOfSale): RedirectResponse
    {
        abort_unless($this->context->canAccessBranch($pointOfSale->branch_id), 404);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->service->archivePointOfSale($pointOfSale, $data['reason']);

        return redirect()->route('branches.show', $pointOfSale->loadMissing('branch')->branch)->with('status', 'Punto de venta archivado.');
    }

    /** @return array{code: string, name: string} */
    private function validated(Request $request): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        /** @var array{code: string, name: string} */
        return $request->validate([
            'code' => ['required', 'regex:/^[A-Z0-9]{4}$/'],
            'name' => ['required', 'string', 'max:80'],
        ], ['code.regex' => 'El código tiene 4 caracteres: letras mayúsculas o dígitos.']);
    }
}
