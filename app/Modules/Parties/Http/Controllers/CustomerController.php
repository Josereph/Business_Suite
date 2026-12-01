<?php

namespace App\Modules\Parties\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Services\PartyService;
use App\Modules\Receivables\Models\CustomerPayment;
use App\Modules\Receivables\Models\Receivable;
use App\Modules\Receivables\Services\CollectionService;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleReturn;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function __construct(private readonly PartyService $service) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'segment' => ['nullable', 'string', 'max:40'],
            'status' => ['nullable', 'in:active,archived'],
            'credit' => ['nullable', 'in:with_balance,enabled'],
        ]);

        $customers = Customer::query()
            ->where('status', $filters['status'] ?? 'active')
            ->when($filters['q'] ?? null, function ($q, $term) {
                $like = '%'.addcslashes((string) $term, '%_\\').'%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('trade_name', 'like', $like)
                    ->orWhere('document_number', (string) $term)->orWhere('nit', (string) $term)->orWhere('phone', 'like', $like)->orWhere('email', 'like', $like));
            })
            ->when($filters['segment'] ?? null, fn ($q, $s) => $q->where('segment', $s))
            ->when(($filters['credit'] ?? null) === 'enabled', fn ($q) => $q->where('credit_enabled', true))
            ->when(($filters['credit'] ?? null) === 'with_balance', fn ($q) => $q->whereIn('id', Receivable::query()->where('status', 'open')->select('customer_id')))
            ->withSum(['receivables as open_balance' => fn ($q) => $q->where('status', 'open')], 'balance')
            ->orderBy('name')->paginate(30)->withQueryString();

        return view('parties.customers.index', [
            'customers' => $customers,
            'filters' => $filters,
            'segments' => Customer::query()->whereNotNull('segment')->distinct()->orderBy('segment')->pluck('segment'),
        ]);
    }

    public function create(): View
    {
        return view('parties.customers.form', ['customer' => new Customer(['kind' => 'person', 'credit_enabled' => false, 'credit_limit' => '0.00', 'credit_days' => 0])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $customer = $this->service->saveCustomer($this->validated($request), null, (bool) $request->user()?->can('customers.credit'));

        return redirect()->route('customers.show', $customer)->with('status', 'Cliente creado.');
    }

    /** Alta rápida desde el POS (JSON). */
    public function quickStore(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'document_type' => ['nullable', Rule::in(array_keys(Customer::DOCUMENT_TYPES))],
            'document_number' => ['nullable', 'string', 'max:30'],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);
        $customer = $this->service->saveCustomer($data + ['kind' => 'person'], null, false);

        return response()->json(['data' => ['ulid' => $customer->ulid, 'name' => $customer->name, 'document' => $customer->displayDocument(), 'credit' => false]], 201);
    }

    public function search(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q'));
        $like = '%'.addcslashes($term, '%_\\').'%';

        $customers = $term === '' ? collect() : Customer::query()->where('status', 'active')
            ->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('document_number', $term)->orWhere('nit', $term)->orWhere('phone', 'like', $like))
            ->withSum(['receivables as open_balance' => fn ($q) => $q->where('status', 'open')], 'balance')
            ->orderBy('name')->limit(10)->get();

        return response()->json(['data' => $customers->map(fn (Customer $c) => [
            'ulid' => $c->ulid, 'name' => $c->name, 'document' => $c->displayDocument(), 'credit' => $c->credit_enabled,
            'credit_limit' => (string) $c->credit_limit, 'balance' => (string) ($c->getAttribute('open_balance') ?? '0'),
        ])->values()]);
    }

    public function show(Customer $customer, CollectionService $collections): View
    {
        $customer->load(['customerNotes.user']);

        return view('parties.customers.show', [
            'customer' => $customer,
            'aging' => $collections->aging($customer),
            'receivables' => Receivable::query()->with('sale')->where('customer_id', $customer->id)->orderByRaw("status = 'open' DESC")->orderBy('due_date')->limit(50)->get(),
            'payments' => CustomerPayment::query()->with('paymentMethod')->where('customer_id', $customer->id)->latest('id')->limit(20)->get(),
            'sales' => Sale::query()->where('customer_id', $customer->id)->latest('id')->limit(20)->get(),
            'returns' => SaleReturn::query()->whereIn('sale_id', Sale::query()->where('customer_id', $customer->id)->select('id'))->latest('id')->limit(10)->get(),
            'stats' => [
                'count' => Sale::query()->where('customer_id', $customer->id)->where('status', 'completed')->count(),
                'total' => (string) Sale::query()->where('customer_id', $customer->id)->where('status', 'completed')->sum('total'),
                'last' => Sale::query()->where('customer_id', $customer->id)->where('status', 'completed')->max('business_date'),
            ],
        ]);
    }

    public function edit(Customer $customer): View
    {
        return view('parties.customers.form', ['customer' => $customer]);
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        $this->service->saveCustomer($this->validated($request), $customer, (bool) $request->user()?->can('customers.credit'));

        return redirect()->route('customers.show', $customer)->with('status', 'Cliente actualizado.');
    }

    public function archive(Customer $customer): RedirectResponse
    {
        $this->service->setStatus($customer, $customer->status === 'active' ? 'archived' : 'active');

        return redirect()->route('customers.show', $customer)->with('status', 'Estado del cliente actualizado.');
    }

    public function note(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $this->service->addNote($customer, $data['body']);

        return redirect()->route('customers.show', $customer)->with('status', 'Nota agregada.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'kind' => ['required', 'in:person,company'],
            'name' => ['required', 'string', 'max:200'],
            'trade_name' => ['nullable', 'string', 'max:200'],
            'document_type' => ['nullable', Rule::in(array_keys(Customer::DOCUMENT_TYPES))],
            'document_number' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-]+$/'],
            'nit' => ['nullable', 'regex:/^[0-9\-]{9,17}$/'],
            'nrc' => ['nullable', 'regex:/^[0-9\-]{1,10}$/'],
            'economic_activity' => ['nullable', 'string', 'max:200'],
            'email' => ['nullable', 'email:rfc', 'max:191'],
            'phone' => ['nullable', 'regex:/^[0-9+()\-\s]{7,30}$/'],
            'address_line' => ['nullable', 'string', 'max:255'],
            'department_code' => ['nullable', 'regex:/^\d{2}$/'],
            'municipality_code' => ['nullable', 'regex:/^\d{2,4}$/'],
            'district_code' => ['nullable', 'regex:/^\d{2,6}$/'],
            'segment' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'credit_enabled' => ['boolean'],
            'credit_limit' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'credit_days' => ['nullable', 'integer', 'min:0', 'max:365'],
        ]);

        $data['nit'] = isset($data['nit']) ? preg_replace('/\D/', '', (string) $data['nit']) : null;
        $data['nrc'] = isset($data['nrc']) ? preg_replace('/\D/', '', (string) $data['nrc']) : null;
        $data['credit_enabled'] = $request->boolean('credit_enabled');
        $data['credit_limit'] = (string) ($data['credit_limit'] ?? '0');
        $data['credit_days'] = (int) ($data['credit_days'] ?? 0);

        return $data;
    }
}
