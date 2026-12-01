<?php

namespace App\Modules\Expenses\Http\Controllers;

use App\Core\Tenancy\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Services\ExpenseService;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Treasury\Models\PaymentMethod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ExpenseController extends Controller
{
    public function __construct(
        private readonly ExpenseService $expenses,
        private readonly CompanyContext $context,
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'category' => ['nullable', 'string', 'size:26'],
        ]);
        $allowed = $this->context->allowedBranchIds();

        $query = Expense::query()->with(['category', 'paymentMethod', 'user', 'supplier'])
            ->when($allowed !== null, fn ($q) => $q->whereIn('branch_id', $allowed))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->where('business_date', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->where('business_date', '<=', $d))
            ->when($filters['category'] ?? null, fn ($q, $c) => $q->whereIn('expense_category_id', ExpenseCategory::query()->where('ulid', $c)->select('id')));

        return view('expenses.index', [
            'expenses' => (clone $query)->latest('id')->paginate(30)->withQueryString(),
            'total' => (string) (clone $query)->where('status', 'confirmed')->sum('amount'),
            'filters' => $filters,
            'categories' => ExpenseCategory::query()->where('status', 'active')->orderBy('name')->get(),
            'methods' => PaymentMethod::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'suppliers' => Supplier::query()->where('status', 'active')->orderBy('name')->get(),
            'idempotency' => (string) Str::uuid(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'category' => ['required', 'string', 'size:26'],
            'method' => ['required', 'string', 'size:26'],
            'amount' => ['required', 'string', 'max:20'],
            'description' => ['required', 'string', 'max:255'],
            'document_number' => ['nullable', 'string', 'max:40'],
            'supplier' => ['nullable', 'string', 'size:26'],
            'idempotency_key' => ['required', 'string', 'size:36'],
        ]);

        $this->expenses->register(
            ExpenseCategory::query()->where('ulid', $data['category'])->firstOrFail(),
            PaymentMethod::query()->where('ulid', $data['method'])->where('is_active', true)->firstOrFail(),
            $data['amount'],
            $data['description'],
            $data['document_number'] ?? null,
            ! empty($data['supplier']) ? Supplier::query()->where('ulid', $data['supplier'])->firstOrFail() : null,
            $data['idempotency_key'],
        );

        return redirect()->route('expenses.index')->with('status', 'Gasto registrado.');
    }

    public function void(Request $request, Expense $expense): RedirectResponse
    {
        abort_unless($this->context->canAccessBranch($expense->branch_id), 404);
        $this->expenses->void($expense, (string) $request->validate(['reason' => ['required', 'string', 'max:500']])['reason']);

        return redirect()->route('expenses.index')->with('status', 'Gasto anulado.');
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80']]);
        abort_if(ExpenseCategory::query()->where('name', $data['name'])->exists(), 422, 'Ya existe esa categoría.');
        ExpenseCategory::query()->create(['name' => $data['name'], 'status' => 'active']);

        return redirect()->route('expenses.index')->with('status', 'Categoría creada.');
    }
}
