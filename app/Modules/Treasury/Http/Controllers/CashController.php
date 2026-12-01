<?php

namespace App\Modules\Treasury\Http\Controllers;

use App\Core\Tenancy\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Branches\Models\PointOfSale;
use App\Modules\Treasury\Models\CashSession;
use App\Modules\Treasury\Models\FinancialMovement;
use App\Modules\Treasury\Services\CashService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Mi caja (apertura, movimientos, arqueo y cierre) e historial de turnos. */
class CashController extends Controller
{
    public function __construct(
        private readonly CashService $cash,
        private readonly CompanyContext $context,
    ) {}

    public function mine(): View
    {
        $session = $this->cash->currentFor((int) Auth::id());
        $busy = CashSession::query()->where('status', CashSession::OPEN)->pluck('opened_by', 'point_of_sale_id');

        return view('treasury.cash', [
            'session' => $session?->load(['pointOfSale', 'opener']),
            'summary' => $session !== null ? $this->cash->summary($session) : null,
            'movements' => $session !== null ? FinancialMovement::query()->with(['paymentMethod', 'user'])->where('cash_session_id', $session->id)->latest('id')->limit(50)->get() : collect(),
            'pointsOfSale' => PointOfSale::query()->where('branch_id', $this->context->currentBranchId())->where('status', 'active')->orderBy('code')->get(),
            'busy' => $busy,
        ]);
    }

    public function open(Request $request): RedirectResponse
    {
        $data = $request->validate(['pos' => ['required', 'string', 'size:26'], 'opening_amount' => ['required', 'string', 'max:20']]);
        $pos = PointOfSale::query()->where('ulid', $data['pos'])->firstOrFail();
        $this->cash->open($pos, $data['opening_amount']);

        return redirect()->route('pos.terminal')->with('status', 'Turno abierto. ¡Buenas ventas!');
    }

    public function movement(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'direction' => ['required', 'in:in,out'],
            'amount' => ['required', 'string', 'max:20'],
            'description' => ['required', 'string', 'max:255'],
        ]);
        $session = $this->cash->currentFor((int) Auth::id()) ?? abort(409, 'No tienes un turno abierto.');
        $this->cash->cashMovement($session, $data['direction'], $data['amount'], $data['description']);

        return redirect()->route('cash.mine')->with('status', $data['direction'] === 'in' ? 'Ingreso registrado.' : 'Retiro registrado.');
    }

    public function close(Request $request): RedirectResponse
    {
        $data = $request->validate(['counted_cash' => ['required', 'string', 'max:20'], 'notes' => ['nullable', 'string', 'max:500']]);
        $session = $this->cash->currentFor((int) Auth::id()) ?? abort(409, 'No tienes un turno abierto.');
        $closed = $this->cash->close($session, $data['counted_cash'], $data['notes'] ?? null);

        return redirect()->route('cash.show', $closed)->with('status', 'Caja cerrada.');
    }

    public function index(Request $request): View
    {
        $allowed = $this->context->allowedBranchIds();

        return view('treasury.sessions', [
            'sessions' => CashSession::query()->with(['pointOfSale', 'opener', 'branch'])
                ->when($allowed !== null, fn ($q) => $q->whereIn('branch_id', $allowed))
                ->when(! $request->user()?->can('cash.view'), fn ($q) => $q->where('opened_by', Auth::id()))
                ->latest('id')->paginate(30),
        ]);
    }

    public function show(CashSession $session, Request $request): View
    {
        abort_unless($this->context->canAccessBranch($session->branch_id), 404);
        abort_unless($session->opened_by === Auth::id() || (bool) $request->user()?->can('cash.view'), 404);

        return view('treasury.session', [
            'session' => $session->load(['pointOfSale', 'opener', 'closer', 'branch']),
            'summary' => $this->cash->summary($session),
            'movements' => FinancialMovement::query()->with(['paymentMethod', 'user'])->where('cash_session_id', $session->id)->orderBy('id')->get(),
            'print' => $request->boolean('imprimir'),
        ]);
    }
}
