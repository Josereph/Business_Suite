<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Core\Tenancy\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Branches\Models\Branch;
use App\Modules\Catalog\Support\LineInput;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\Transfer;
use App\Modules\Inventory\Services\InventoryService;
use App\Modules\Inventory\Services\StockOperationsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Ajustes, transferencias y conteos físicos. */
class InventoryDocumentController extends Controller
{
    public function __construct(
        private readonly StockOperationsService $ops,
        private readonly CompanyContext $context,
    ) {}

    // ---------------------------------------------------------------- Ajustes

    public function adjustments(): View
    {
        $allowed = $this->context->allowedBranchIds();

        return view('inventory.adjustments.index', [
            'adjustments' => StockAdjustment::query()->with(['branch', 'user'])->withCount('lines')
                ->when($allowed !== null, fn ($q) => $q->whereIn('branch_id', $allowed))
                ->latest('id')->paginate(30),
        ]);
    }

    public function createAdjustment(): View
    {
        return view('inventory.adjustments.form');
    }

    public function storeAdjustment(Request $request): RedirectResponse
    {
        $data = $request->validate(['kind' => ['required', 'in:entry,exit,waste'], 'reason' => ['required', 'string', 'max:255']]);
        $branch = $this->currentBranch();
        $adjustment = $this->ops->adjust($branch, $data['kind'], $data['reason'], LineInput::read($request, ['unit_cost']));

        return redirect()->route('adjustments.show', $adjustment)->with('status', 'Ajuste registrado.');
    }

    public function showAdjustment(StockAdjustment $adjustment): View
    {
        abort_unless($this->context->canAccessBranch($adjustment->branch_id), 404);

        return view('inventory.adjustments.show', ['adjustment' => $adjustment->load(['lines.product.unit', 'branch', 'user'])]);
    }

    // ---------------------------------------------------------------- Transferencias

    public function transfers(Request $request): View
    {
        $allowed = $this->context->allowedBranchIds();

        return view('inventory.transfers.index', [
            'transfers' => Transfer::query()->with(['fromBranch', 'toBranch', 'dispatcher'])->withCount('lines')
                ->when($allowed !== null, fn ($q) => $q->where(fn ($w) => $w->whereIn('from_branch_id', $allowed)->orWhereIn('to_branch_id', $allowed)))
                ->when($request->query('status') === 'transit', fn ($q) => $q->where('status', Transfer::DISPATCHED))
                ->latest('id')->paginate(30)->withQueryString(),
        ]);
    }

    public function createTransfer(): View
    {
        return view('inventory.transfers.form', [
            'from' => $this->currentBranch(),
            'destinations' => Branch::query()->where('status', 'active')->whereKeyNot($this->context->currentBranchId())->orderBy('code')->get(),
        ]);
    }

    public function storeTransfer(Request $request): RedirectResponse
    {
        $data = $request->validate(['to' => ['required', 'string', 'size:26'], 'notes' => ['nullable', 'string', 'max:500']]);
        $to = Branch::query()->where('ulid', $data['to'])->firstOrFail();
        $transfer = $this->ops->dispatchTransfer($this->currentBranch(), $to, LineInput::read($request), $data['notes'] ?? null);

        return redirect()->route('transfers.show', $transfer)->with('status', 'Transferencia despachada. La mercadería queda en tránsito hasta que el destino la reciba.');
    }

    public function showTransfer(Transfer $transfer): View
    {
        abort_unless($this->context->canAccessBranch($transfer->from_branch_id) || $this->context->canAccessBranch($transfer->to_branch_id), 404);

        return view('inventory.transfers.show', [
            'transfer' => $transfer->load(['lines.product.unit', 'fromBranch', 'toBranch', 'dispatcher', 'receiver']),
            'canReceive' => $transfer->status === Transfer::DISPATCHED && $this->context->canAccessBranch($transfer->to_branch_id),
        ]);
    }

    public function receiveTransfer(Request $request, Transfer $transfer): RedirectResponse
    {
        $data = $request->validate(['received' => ['required', 'array'], 'received.*' => ['nullable', 'string', 'max:20'], 'notes' => ['nullable', 'string', 'max:500']]);
        $this->ops->receiveTransfer($transfer, array_map('strval', array_filter($data['received'], fn ($v) => $v !== null)), $data['notes'] ?? null);

        return redirect()->route('transfers.show', $transfer)->with('status', 'Transferencia recibida.');
    }

    // ---------------------------------------------------------------- Conteos físicos

    public function counts(): View
    {
        $allowed = $this->context->allowedBranchIds();

        return view('inventory.counts.index', [
            'counts' => StockCount::query()->with(['branch', 'creator'])->withCount('lines')
                ->when($allowed !== null, fn ($q) => $q->whereIn('branch_id', $allowed))
                ->latest('id')->paginate(30),
        ]);
    }

    public function storeCount(Request $request): RedirectResponse
    {
        $data = $request->validate(['scope' => ['required', 'in:all,selected'], 'notes' => ['nullable', 'string', 'max:500']]);
        $ids = $data['scope'] === 'selected' ? array_column(LineInput::read($request), 'product_id') : [];
        $count = $this->ops->openCount($this->currentBranch(), $ids, $data['notes'] ?? null);

        return redirect()->route('counts.show', $count)->with('status', 'Conteo abierto. Registra las cantidades físicas.');
    }

    public function showCount(StockCount $count, InventoryService $inventory): View
    {
        abort_unless($this->context->canAccessBranch($count->branch_id), 404);
        $count->load(['lines.product.unit', 'branch', 'creator']);

        return view('inventory.counts.show', [
            'count' => $count,
            'system' => $count->status === StockCount::OPEN
                ? $count->lines->mapWithKeys(fn ($l) => [$l->id => (string) $inventory->balance($count->branch_id, $l->product_id)->quantity])
                : collect(),
        ]);
    }

    public function saveCount(Request $request, StockCount $count): RedirectResponse
    {
        abort_unless($this->context->canAccessBranch($count->branch_id), 404);
        $data = $request->validate(['counted' => ['required', 'array'], 'counted.*' => ['nullable', 'string', 'max:20']]);
        $this->ops->recordCount($count, $data['counted']);

        if ($request->input('action') === 'approve') {
            abort_unless((bool) $request->user()?->can('inventory.count.approve'), 403);
            $this->ops->approveCount($count, (string) $request->input('reason', 'Conteo físico'));

            return redirect()->route('counts.show', $count)->with('status', 'Conteo aprobado: las diferencias se aplicaron al inventario.');
        }

        if ($request->input('action') === 'cancel') {
            $this->ops->cancelCount($count);

            return redirect()->route('counts.index')->with('status', 'Conteo cancelado.');
        }

        return redirect()->route('counts.show', $count)->with('status', 'Cantidades guardadas.');
    }

    private function currentBranch(): Branch
    {
        return Branch::query()->findOrFail($this->context->currentBranchId());
    }
}
