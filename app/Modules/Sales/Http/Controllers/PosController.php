<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Core\Money\Dec;
use App\Core\Support\BusinessDate;
use App\Core\Support\UserFacingException;
use App\Core\Tenancy\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Sales\Models\HeldSale;
use App\Modules\Sales\Models\Quote;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Services\SaleService;
use App\Modules\Treasury\Models\PaymentMethod;
use App\Modules\Treasury\Services\CashService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Terminal de punto de venta. La pantalla solo arma el carrito: el servidor
 * recalcula todo al confirmar. La confirmación lleva una clave de
 * idempotencia generada en el navegador: reintentar no duplica la venta.
 */
class PosController extends Controller
{
    public function __construct(
        private readonly SaleService $sales,
        private readonly CashService $cash,
        private readonly CompanyContext $context,
    ) {}

    public function terminal(Request $request): View|RedirectResponse
    {
        $session = $this->cash->currentFor((int) Auth::id());

        if ($session === null) {
            return redirect()->route('cash.mine')->with('error', 'Abre tu turno de caja para empezar a vender.');
        }

        $quote = $request->query('cotizacion') !== null
            ? Quote::query()->with('items.product')->where('ulid', (string) $request->query('cotizacion'))->where('status', Quote::OPEN)->first()
            : null;

        return view('sales.pos', [
            'session' => $session->load('pointOfSale'),
            'methods' => PaymentMethod::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'company' => $this->context->company(),
            'held' => HeldSale::query()->where('branch_id', $session->branch_id)->latest('id')->limit(20)->get(),
            'quote' => $quote,
            'canDiscount' => (bool) $request->user()?->can('sales.discount'),
            'canCredit' => (bool) $request->user()?->can('sales.credit'),
        ]);
    }

    public function confirm(Request $request): JsonResponse
    {
        $data = $request->validate([
            'idempotency_key' => ['required', 'string', 'size:36'],
            'customer' => ['nullable', 'string', 'size:26'],
            'quote' => ['nullable', 'string', 'size:26'],
            'notes' => ['nullable', 'string', 'max:500'],
            'credit_override' => ['boolean'],
            'lines' => ['required', 'array', 'min:1', 'max:300'],
            'lines.*.product' => ['required', 'string', 'size:26'],
            'lines.*.presentation' => ['nullable', 'string', 'size:26'],
            'lines.*.quantity' => ['required', 'string', 'max:20'],
            'lines.*.discount' => ['nullable', 'string', 'max:20'],
            'payments' => ['array', 'max:10'],
            'payments.*.method' => ['required', 'string', 'size:26'],
            'payments.*.amount' => ['required', 'string', 'max:20'],
            'payments.*.reference' => ['nullable', 'string', 'max:60'],
            'held' => ['nullable', 'string', 'size:26'],
        ]);

        $sale = $this->sales->confirm($data);

        if (! empty($data['held'])) {
            HeldSale::query()->where('ulid', $data['held'])->delete();
        }

        return response()->json(['data' => [
            'ulid' => $sale->ulid,
            'number' => $sale->displayNumber(),
            'total' => $sale->total,
            'change' => $sale->change_amount,
            'credit' => $sale->credit_amount,
            'ticket_url' => route('sales.ticket', $sale),
        ]], 201);
    }

    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate([
            'lines' => ['required', 'array', 'min:1', 'max:300'],
            'lines.*.product' => ['required', 'string', 'size:26'],
            'lines.*.presentation' => ['nullable', 'string', 'size:26'],
            'lines.*.quantity' => ['required', 'string', 'max:20'],
            'lines.*.discount' => ['nullable', 'string', 'max:20'],
        ]);

        return response()->json(['data' => $this->sales->preview($data['lines'])]);
    }

    /** Venta en espera: guarda el carrito sin afectar inventario, caja ni saldos. */
    public function hold(Request $request): JsonResponse
    {
        $data = $request->validate([
            'label' => ['nullable', 'string', 'max:80'],
            'payload' => ['required', 'array'],
            'payload.lines' => ['required', 'array', 'min:1', 'max:300'],
            'payload.cart' => ['required', 'array', 'min:1', 'max:300'],
            'payload.customer' => ['nullable', 'array'],
            'payload.quote' => ['nullable', 'string', 'size:26'],
        ]);

        $session = $this->cash->currentFor((int) Auth::id()) ?? throw new UserFacingException('Abre tu turno de caja.', 409);
        $held = HeldSale::query()->create([
            'branch_id' => $session->branch_id,
            'user_id' => Auth::id(),
            'label' => $data['label'] ?? 'Venta en espera '.BusinessDate::now()->format('H:i'),
            'payload' => $data['payload'],
        ]);

        return response()->json(['data' => ['ulid' => $held->ulid, 'label' => $held->label]], 201);
    }

    public function held(HeldSale $held): JsonResponse
    {
        abort_unless($this->context->canAccessBranch($held->branch_id), 404);

        return response()->json(['data' => ['ulid' => $held->ulid, 'label' => $held->label, 'payload' => $held->payload]]);
    }

    public function discardHeld(HeldSale $held): JsonResponse
    {
        abort_unless($this->context->canAccessBranch($held->branch_id), 404);
        $held->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    /** Totales del turno para la barra del POS. */
    public function status(): JsonResponse
    {
        $session = $this->cash->currentFor((int) Auth::id());

        return response()->json(['data' => $session === null ? null : [
            'expected_cash' => $this->cash->expectedCash($session),
            'sales_today' => Dec::money((string) Sale::query()->where('cash_session_id', $session->id)->where('status', 'completed')->sum('total')),
        ]]);
    }
}
