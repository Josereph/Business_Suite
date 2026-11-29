<?php

namespace App\Modules\Branches\Http\Controllers;

use App\Core\Tenancy\CompanyContext;
use App\Core\Tenancy\Middleware\ResolveCompanyContext;
use App\Core\Tenancy\Models\Membership;
use App\Http\Controllers\Controller;
use App\Modules\Branches\Http\Requests\BranchRequest;
use App\Modules\Branches\Models\Branch;
use App\Modules\Branches\Services\BranchService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class BranchController extends Controller
{
    public function __construct(
        private readonly BranchService $service,
        private readonly CompanyContext $context,
    ) {}

    public function index(Request $request): View
    {
        $allowed = $this->context->allowedBranchIds();
        $status = $request->query('status') === 'archived' ? Branch::ARCHIVED : Branch::ACTIVE;

        $branches = Branch::query()
            ->when($allowed !== null, fn ($q) => $q->whereIn('id', $allowed))
            ->where('status', $status)
            ->with(['manager.user'])
            ->withCount(['pointsOfSale' => fn ($q) => $q->where('status', 'active')])
            ->orderBy('code')
            ->paginate(25)->withQueryString();

        return view('branches.index', compact('branches', 'status'));
    }

    public function create(): View
    {
        return view('branches.form', ['branch' => new Branch, 'managers' => $this->managers()]);
    }

    public function store(BranchRequest $request): RedirectResponse
    {
        $branch = $this->service->create($this->payload($request));

        return redirect()->route('branches.show', $branch)->with('status', 'Sucursal creada.');
    }

    public function show(Branch $branch): View
    {
        $this->authorizeBranch($branch);
        $branch->load(['manager.user', 'pointsOfSale' => fn ($q) => $q->orderBy('status')->orderBy('code')]);

        return view('branches.show', compact('branch'));
    }

    public function edit(Branch $branch): View
    {
        $this->authorizeBranch($branch);

        return view('branches.form', ['branch' => $branch, 'managers' => $this->managers()]);
    }

    public function update(BranchRequest $request, Branch $branch): RedirectResponse
    {
        $this->authorizeBranch($branch);
        $this->service->update($branch, $this->payload($request));

        return redirect()->route('branches.show', $branch)->with('status', 'Sucursal actualizada.');
    }

    public function archive(Request $request, Branch $branch): RedirectResponse
    {
        $this->authorizeBranch($branch);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->service->archive($branch, $data['reason']);

        return redirect()->route('branches.index')->with('status', 'Sucursal archivada.');
    }

    public function restore(Branch $branch): RedirectResponse
    {
        $this->authorizeBranch($branch);
        $this->service->restore($branch);

        return redirect()->route('branches.show', $branch)->with('status', 'Sucursal reactivada.');
    }

    /** Cambia la sucursal de trabajo de la sesión (solo entre las autorizadas). */
    public function switch(Request $request): RedirectResponse
    {
        $request->validate(['branch' => ['required', 'string', 'size:26']]);
        $branch = Branch::query()->where('ulid', (string) $request->input('branch'))->where('status', Branch::ACTIVE)->first();

        abort_if($branch === null || ! $this->context->canAccessBranch($branch->id), 404);
        $request->session()->put(ResolveCompanyContext::SESSION_BRANCH, $branch->id);

        return back()->with('status', "Trabajando en {$branch->name}.");
    }

    /** Sucursal no autorizada: misma respuesta que inexistente. */
    private function authorizeBranch(Branch $branch): void
    {
        abort_unless($this->context->canAccessBranch($branch->id), 404);
    }

    /** @return array<string, mixed> */
    private function payload(BranchRequest $request): array
    {
        $data = Arr::except($request->validated(), ['manager']);
        $manager = $request->validated('manager');
        $data['manager_membership_id'] = $manager !== null
            ? (Membership::query()->where('ulid', $manager)->value('id') ?? abort(422, 'Responsable no válido.'))
            : null;

        return $data;
    }

    /** @return Collection<int, Membership> */
    private function managers(): Collection
    {
        return Membership::query()->where('status', Membership::STATUS_ACTIVE)->with('user')->get()
            ->sortBy(fn (Membership $m) => $m->user->name)->values();
    }
}
