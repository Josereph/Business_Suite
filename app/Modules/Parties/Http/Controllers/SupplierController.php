<?php

namespace App\Modules\Parties\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Parties\Services\PartyService;
use App\Modules\Payables\Models\Payable;
use App\Modules\Payables\Models\SupplierPayment;
use App\Modules\Purchasing\Models\Purchase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SupplierController extends Controller
{
    public function __construct(private readonly PartyService $service) {}

    public function index(Request $request): View
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', 'in:active,archived']]);

        $suppliers = Supplier::query()
            ->where('status', $filters['status'] ?? 'active')
            ->when($filters['q'] ?? null, function ($q, $term) {
                $like = '%'.addcslashes((string) $term, '%_\\').'%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('trade_name', 'like', $like)->orWhere('nit', (string) $term)->orWhere('contact_name', 'like', $like));
            })
            ->withSum(['payables as open_balance' => fn ($q) => $q->where('status', 'open')], 'balance')
            ->orderBy('name')->paginate(30)->withQueryString();

        return view('parties.suppliers.index', compact('suppliers', 'filters'));
    }

    public function create(): View
    {
        return view('parties.suppliers.form', ['supplier' => new Supplier(['payment_terms_days' => 0])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $supplier = $this->service->saveSupplier($this->validated($request));

        return redirect()->route('suppliers.show', $supplier)->with('status', 'Proveedor creado.');
    }

    public function show(Supplier $supplier): View
    {
        return view('parties.suppliers.show', [
            'supplier' => $supplier,
            'payables' => Payable::query()->with('purchase')->where('supplier_id', $supplier->id)->orderByRaw("status = 'open' DESC")->orderBy('due_date')->limit(50)->get(),
            'purchases' => Purchase::query()->where('supplier_id', $supplier->id)->latest('id')->limit(20)->get(),
            'payments' => SupplierPayment::query()->with('paymentMethod')->where('supplier_id', $supplier->id)->latest('id')->limit(20)->get(),
        ]);
    }

    public function edit(Supplier $supplier): View
    {
        return view('parties.suppliers.form', ['supplier' => $supplier]);
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $this->service->saveSupplier($this->validated($request), $supplier);

        return redirect()->route('suppliers.show', $supplier)->with('status', 'Proveedor actualizado.');
    }

    public function archive(Supplier $supplier): RedirectResponse
    {
        $this->service->setStatus($supplier, $supplier->status === 'active' ? 'archived' : 'active');

        return redirect()->route('suppliers.show', $supplier)->with('status', 'Estado del proveedor actualizado.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'trade_name' => ['nullable', 'string', 'max:200'],
            'nit' => ['nullable', 'regex:/^[0-9\-]{9,17}$/'],
            'nrc' => ['nullable', 'regex:/^[0-9\-]{1,10}$/'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email:rfc', 'max:191'],
            'phone' => ['nullable', 'regex:/^[0-9+()\-\s]{7,30}$/'],
            'address_line' => ['nullable', 'string', 'max:255'],
            'department_code' => ['nullable', 'regex:/^\d{2}$/'],
            'municipality_code' => ['nullable', 'regex:/^\d{2,4}$/'],
            'district_code' => ['nullable', 'regex:/^\d{2,6}$/'],
            'payment_terms_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $data['nit'] = isset($data['nit']) ? preg_replace('/\D/', '', (string) $data['nit']) : null;
        $data['nrc'] = isset($data['nrc']) ? preg_replace('/\D/', '', (string) $data['nrc']) : null;

        return $data;
    }
}
