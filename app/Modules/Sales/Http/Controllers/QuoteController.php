<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Core\Support\BusinessDate;
use App\Core\Tenancy\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Parties\Models\Customer;
use App\Modules\Sales\Models\Quote;
use App\Modules\Sales\Services\QuoteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class QuoteController extends Controller
{
    public function __construct(
        private readonly QuoteService $quotes,
        private readonly CompanyContext $context,
    ) {}

    public function index(Request $request): View
    {
        $allowed = $this->context->allowedBranchIds();

        return view('sales.quotes.index', [
            'quotes' => Quote::query()->with(['user', 'customer'])
                ->when($allowed !== null, fn ($q) => $q->whereIn('branch_id', $allowed))
                ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
                ->latest('id')->paginate(30)->withQueryString(),
        ]);
    }

    public function create(): View
    {
        return view('sales.quotes.form', ['quote' => new Quote(['valid_until' => BusinessDate::now()->addDays(15)])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $quote = $this->quotes->save(null, $data['customer'], $data['customer_name'], $data['valid_until'], $data['lines'], $data['notes']);

        return redirect()->route('quotes.show', $quote)->with('status', 'Cotización guardada.');
    }

    public function show(Quote $quote, Request $request): View
    {
        abort_unless($this->context->canAccessBranch($quote->branch_id), 404);

        return view('sales.quotes.show', [
            'quote' => $quote->load(['items.product', 'customer', 'user', 'branch', 'sale']),
            'company' => $this->context->company(),
            'print' => $request->boolean('imprimir'),
        ]);
    }

    public function edit(Quote $quote): View
    {
        abort_unless($this->context->canAccessBranch($quote->branch_id), 404);

        return view('sales.quotes.form', ['quote' => $quote->load(['items.product.unit', 'customer'])]);
    }

    public function update(Request $request, Quote $quote): RedirectResponse
    {
        abort_unless($this->context->canAccessBranch($quote->branch_id), 404);
        $data = $this->validated($request);
        $this->quotes->save($quote, $data['customer'], $data['customer_name'], $data['valid_until'], $data['lines'], $data['notes']);

        return redirect()->route('quotes.show', $quote)->with('status', 'Cotización actualizada.');
    }

    public function cancel(Quote $quote): RedirectResponse
    {
        abort_unless($this->context->canAccessBranch($quote->branch_id), 404);
        $this->quotes->cancel($quote);

        return redirect()->route('quotes.show', $quote)->with('status', 'Cotización cancelada.');
    }

    /** @return array{customer: Customer|null, customer_name: string|null, valid_until: string, notes: string|null, lines: list<array{product: string, quantity: string, discount: string|null}>} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'customer' => ['nullable', 'string', 'size:26'],
            'customer_name' => ['nullable', 'string', 'max:200'],
            'valid_until' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:300'],
            'lines.*.product' => ['required', 'string', 'size:26'],
            'lines.*.quantity' => ['required', 'string', 'max:20'],
            'lines.*.discount' => ['nullable', 'string', 'max:20'],
        ], ['lines.required' => 'Agrega al menos un producto.']);

        return [
            'customer' => ! empty($data['customer']) ? Customer::query()->where('ulid', $data['customer'])->firstOrFail() : null,
            'customer_name' => $data['customer_name'] ?? null,
            'valid_until' => $data['valid_until'],
            'notes' => $data['notes'] ?? null,
            'lines' => array_map(fn ($l) => ['product' => (string) $l['product'], 'quantity' => (string) $l['quantity'], 'discount' => $l['discount'] ?? null], array_values($data['lines'])),
        ];
    }
}
