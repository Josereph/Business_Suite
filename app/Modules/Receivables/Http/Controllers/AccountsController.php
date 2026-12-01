<?php

namespace App\Modules\Receivables\Http\Controllers;

use App\Core\Support\BusinessDate;
use App\Core\Tenancy\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payables\Models\Payable;
use App\Modules\Payables\Services\SupplierPaymentService;
use App\Modules\Receivables\Models\CustomerPayment;
use App\Modules\Receivables\Models\Receivable;
use App\Modules\Receivables\Services\CollectionService;
use App\Modules\Treasury\Models\PaymentMethod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Cuentas por cobrar (cobros, antigüedad) y por pagar (pagos a proveedores). */
class AccountsController extends Controller
{
    public function receivables(Request $request, CollectionService $collections): View
    {
        $filters = $request->validate(['status' => ['nullable', 'in:open,overdue,paid'], 'q' => ['nullable', 'string', 'max:100']]);
        $today = BusinessDate::today();

        return view('accounts.receivables', [
            'receivables' => Receivable::query()->with(['customer', 'sale'])
                ->when(($filters['status'] ?? 'open') === 'open', fn ($q) => $q->where('status', 'open'))
                ->when(($filters['status'] ?? null) === 'overdue', fn ($q) => $q->where('status', 'open')->where('due_date', '<', $today))
                ->when(($filters['status'] ?? null) === 'paid', fn ($q) => $q->where('status', 'paid'))
                ->when($filters['q'] ?? null, fn ($q, $t) => $q->whereIn('customer_id', Customer::query()->where('name', 'like', '%'.addcslashes((string) $t, '%_\\').'%')->select('id')))
                ->orderBy('due_date')->paginate(40)->withQueryString(),
            'aging' => $collections->aging(),
            'filters' => $filters,
        ]);
    }

    public function collectForm(Customer $customer): View
    {
        return view('accounts.collect', [
            'customer' => $customer,
            'open' => Receivable::query()->with('sale')->where('customer_id', $customer->id)->where('status', 'open')->orderBy('due_date')->get(),
            'methods' => PaymentMethod::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'idempotency' => (string) Str::uuid(),
        ]);
    }

    public function collect(Request $request, Customer $customer, CollectionService $collections): RedirectResponse
    {
        $data = $request->validate([
            'method' => ['required', 'string', 'size:26'],
            'amount' => ['required', 'string', 'max:20'],
            'receivables' => ['array'],
            'receivables.*' => ['string', 'size:26'],
            'reference' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'size:36'],
        ]);
        $method = PaymentMethod::query()->where('ulid', $data['method'])->where('is_active', true)->firstOrFail();
        $ids = Receivable::query()->whereIn('ulid', $data['receivables'] ?? [])->where('customer_id', $customer->id)->pluck('id')->map(fn ($i) => (int) $i)->all();

        $payment = $collections->collect($customer, $method, $data['amount'], $ids, $data['reference'] ?? null, $data['notes'] ?? null, $data['idempotency_key']);

        return redirect()->route('receivables.receipt', $payment)->with('status', 'Cobro registrado.');
    }

    public function receipt(CustomerPayment $payment, CompanyContext $context): View
    {
        return view('accounts.receipt', [
            'payment' => $payment->load(['customer', 'paymentMethod', 'user', 'allocations.receivable.sale']),
            'company' => $context->company(),
        ]);
    }

    public function payables(Request $request): View
    {
        $filters = $request->validate(['status' => ['nullable', 'in:open,overdue,paid']]);
        $today = BusinessDate::today();

        return view('accounts.payables', [
            'payables' => Payable::query()->with(['supplier', 'purchase'])
                ->when(($filters['status'] ?? 'open') === 'open', fn ($q) => $q->where('status', 'open'))
                ->when(($filters['status'] ?? null) === 'overdue', fn ($q) => $q->where('status', 'open')->where('due_date', '<', $today))
                ->when(($filters['status'] ?? null) === 'paid', fn ($q) => $q->where('status', 'paid'))
                ->orderBy('due_date')->paginate(40)->withQueryString(),
            'total' => (string) Payable::query()->where('status', 'open')->sum('balance'),
            'overdue' => (string) Payable::query()->where('status', 'open')->where('due_date', '<', $today)->sum('balance'),
            'filters' => $filters,
        ]);
    }

    public function payForm(Supplier $supplier): View
    {
        return view('accounts.pay', [
            'supplier' => $supplier,
            'open' => Payable::query()->with('purchase')->where('supplier_id', $supplier->id)->where('status', 'open')->orderBy('due_date')->get(),
            'methods' => PaymentMethod::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'idempotency' => (string) Str::uuid(),
        ]);
    }

    public function pay(Request $request, Supplier $supplier, SupplierPaymentService $payments): RedirectResponse
    {
        $data = $request->validate([
            'method' => ['required', 'string', 'size:26'],
            'amount' => ['required', 'string', 'max:20'],
            'payables' => ['array'],
            'payables.*' => ['string', 'size:26'],
            'reference' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'size:36'],
        ]);
        $method = PaymentMethod::query()->where('ulid', $data['method'])->where('is_active', true)->firstOrFail();
        $ids = Payable::query()->whereIn('ulid', $data['payables'] ?? [])->where('supplier_id', $supplier->id)->pluck('id')->map(fn ($i) => (int) $i)->all();
        $payments->pay($supplier, $method, $data['amount'], $ids, $data['reference'] ?? null, $data['notes'] ?? null, $data['idempotency_key']);

        return redirect()->route('suppliers.show', $supplier)->with('status', 'Pago registrado.');
    }
}
