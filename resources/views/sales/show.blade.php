@extends('layouts.app')
@section('title', 'Venta '.$sale->displayNumber())
@php $returnable = ! $sale->isVoided() && $sale->items->contains(fn ($i) => \App\Core\Money\Dec::cmp($i->base_quantity, $i->returned_quantity) > 0); @endphp
@section('content')
<x-page-header :title="'Venta '.$sale->displayNumber()" :subtitle="$sale->created_at->setTimezone(\App\Core\Support\BusinessDate::timezone())->format('d/m/Y H:i').' · '.$sale->branch->name.' · '.$sale->user->name" :back="route('sales.index')">
    <x-slot:actions>
        <a class="btn btn-outline-secondary" href="{{ route('sales.ticket', $sale) }}" target="_blank" rel="noopener"><i class="bi bi-printer" aria-hidden="true"></i> Comprobante</a>
        @if ($returnable) @can('sales.return')<button class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#return">Devolver</button>@endcan @endif
        @if (! $sale->isVoided() && $sale->returns->isEmpty()) @can('sales.void')<button class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#void">Anular</button>@endcan @endif
    </x-slot:actions>
</x-page-header>
@if ($sale->isVoided())<div class="alert alert-danger">Venta anulada. Motivo: {{ $sale->void_reason }}</div>@endif
<div class="row g-4">
    <div class="col-lg-8">
        <x-table :heads="['Producto', '>Cantidad', '>Precio', '>Descuento', '>IVA', '>Total', ...($canSeeCosts ? ['>Costo'] : [])]">
            @foreach ($sale->items as $i)
                <tr><td>{{ $i->name }}<div class="small text-secondary">{{ $i->sku }}@if (! \App\Core\Money\Dec::isZero($i->returned_quantity)) · devuelto {{ (float) $i->returned_quantity }}@endif</div></td><td class="bs-num">{{ (float) $i->quantity }} {{ $i->unit_name }}</td><td class="bs-num">@money($i->unit_price)</td><td class="bs-num">@money($i->discount)</td><td class="bs-num">@money($i->tax)</td><td class="bs-num">@money($i->total)</td>@if ($canSeeCosts)<td class="bs-num">@money($i->cost_total)</td>@endif</tr>
            @endforeach
        </x-table>
        @foreach ($sale->returns as $r)<div class="alert alert-secondary mt-3 mb-0">Devolución #{{ $r->number }} por $@money($r->total): $@money($r->refunded_amount) en efectivo y $@money($r->credited_amount) descontados de su deuda. {{ $r->reason }}</div>@endforeach
    </div>
    <div class="col-lg-4"><section class="card"><div class="card-body"><dl class="bs-dl mb-0">
        <dt>Cliente</dt><dd>@if ($sale->customer)<a href="{{ route('customers.show', $sale->customer) }}">{{ $sale->customer_name }}</a>@else Consumidor final @endif</dd>
        <dt>Subtotal sin IVA</dt><dd class="bs-num">@money($sale->subtotal)</dd><dt>IVA</dt><dd class="bs-num">@money($sale->tax_total)</dd><dt>Descuento</dt><dd class="bs-num">@money($sale->discount_total)</dd>
        <dt class="fs-5">Total</dt><dd class="bs-num fs-5 fw-bold">$@money($sale->total)</dd>
        @foreach ($sale->payments as $p)<dt>{{ $p->paymentMethod->name }}</dt><dd class="bs-num">@money($p->amount)@if ($p->reference)<div class="small text-secondary">{{ $p->reference }}</div>@endif</dd>@endforeach
        <dt>Cambio</dt><dd class="bs-num">@money($sale->change_amount)</dd>
        @if ($sale->receivable)<dt>Saldo por cobrar</dt><dd class="bs-num">@money($sale->receivable->balance)<div class="small text-secondary">vence {{ $sale->receivable->due_date->format('d/m/Y') }}</div></dd>@endif
    </dl></div></section></div>
</div>
@if ($returnable) @can('sales.return')
<div class="modal fade" id="return" tabindex="-1" aria-labelledby="return-t" aria-hidden="true"><div class="modal-dialog modal-lg"><form method="POST" action="{{ route('sales.return', $sale) }}" class="modal-content" data-once>@csrf
    <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', (string) \Illuminate\Support\Str::uuid()) }}">
    <div class="modal-header"><h2 class="modal-title h5" id="return-t">Devolución de la venta {{ $sale->displayNumber() }}</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
    <div class="modal-body">
        <table class="table align-middle"><thead><tr><th>Producto</th><th class="text-end">Disponible (unidades base)</th><th class="bs-col-num">Devolver</th><th>Estado</th></tr></thead><tbody>
            @foreach ($sale->items as $i) @php $left = \App\Core\Money\Dec::of($i->base_quantity)->minus($i->returned_quantity); @endphp
                @if ($left->isPositive())<tr><td>{{ $i->name }}</td><td class="bs-num">{{ (float) (string) $left }}</td><td><input class="form-control text-end" inputmode="decimal" name="items[{{ $i->id }}][quantity]" value="0" aria-label="Cantidad a devolver de {{ $i->name }}"></td><td><select class="form-select" name="items[{{ $i->id }}][condition]" aria-label="Estado de {{ $i->name }}"><option value="good">Buen estado</option><option value="damaged">Dañado</option></select></td></tr>@endif
            @endforeach
        </tbody></table>
        <x-select name="refund_type" label="Reembolso" :options="['cash' => 'Efectivo (primero se descuenta lo que deba de esta venta)', 'credit' => 'Solo descontar de su deuda']" />
        <x-field name="reason" label="Motivo" required maxlength="500" />
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-link" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-primary">Registrar devolución</button></div>
</form></div></div>
@endcan @endif
@can('sales.void')
<div class="modal fade" id="void" tabindex="-1" aria-labelledby="void-t" aria-hidden="true"><div class="modal-dialog"><form method="POST" action="{{ route('sales.void', $sale) }}" class="modal-content" data-once>@csrf
    <div class="modal-header"><h2 class="modal-title h5" id="void-t">Anular venta</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
    <div class="modal-body"><p>Los productos regresan al inventario y el dinero sale de la caja. Solo se puede mientras el turno siga abierto.</p><label class="form-label" for="void-reason">Motivo</label><textarea id="void-reason" name="reason" class="form-control" required maxlength="500"></textarea></div>
    <div class="modal-footer"><button type="button" class="btn btn-link" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-danger">Anular</button></div>
</form></div></div>
@endcan
@endsection
