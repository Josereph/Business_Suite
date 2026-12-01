<?php

namespace App\Modules\Treasury\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Modules\Treasury\Models\PaymentMethod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PaymentMethodController extends Controller
{
    public function index(): View
    {
        return view('treasury.payment-methods', ['methods' => PaymentMethod::query()->orderBy('sort_order')->orderBy('name')->get()]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9_-]+$/'],
            'name' => ['required', 'string', 'max:60'],
            'kind' => ['required', Rule::in(array_keys(PaymentMethod::KINDS))],
            'requires_reference' => ['boolean'],
        ]);
        abort_if(PaymentMethod::query()->where('code', strtoupper($data['code']))->exists(), 422, 'Ya existe un método con ese código.');

        DB::transaction(function () use ($data, $request, $audit): void {
            $method = PaymentMethod::query()->create([
                'code' => strtoupper($data['code']), 'name' => $data['name'], 'kind' => $data['kind'],
                'requires_reference' => $request->boolean('requires_reference'), 'is_active' => true,
                'sort_order' => (int) PaymentMethod::query()->max('sort_order') + 1,
            ]);
            $audit->record('payment_method.created', $method, null, $method->only(['code', 'name', 'kind']));
        });

        return redirect()->route('payment-methods.index')->with('status', 'Método de pago creado.');
    }

    public function toggle(PaymentMethod $method, AuditLogger $audit): RedirectResponse
    {
        abort_if($method->isCash() && $method->is_active && PaymentMethod::query()->where('kind', 'cash')->where('is_active', true)->count() <= 1, 422, 'Debe quedar al menos un método de efectivo activo.');

        DB::transaction(function () use ($method, $audit): void {
            $method->forceFill(['is_active' => ! $method->is_active])->save();
            $audit->record('payment_method.'.($method->is_active ? 'enabled' : 'disabled'), $method);
        });

        return redirect()->route('payment-methods.index')->with('status', 'Método de pago actualizado.');
    }
}
