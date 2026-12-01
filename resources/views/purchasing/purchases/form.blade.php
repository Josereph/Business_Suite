@extends('layouts.app')
@section('title', 'Registrar compra')
@php
    $lines = $order ? $order->lines->filter(fn ($l) => \App\Core\Money\Dec::cmp($l->quantity, $l->received_quantity) > 0)->map(fn ($l) => ['product' => ['ulid' => $l->product->ulid, 'name' => $l->product->name, 'sku' => $l->product->sku], 'quantity' => (string) (float) (string) \App\Core\Money\Dec::of($l->quantity)->minus($l->received_quantity), 'unit_cost' => (string) (float) $l->unit_cost])->values()->all() : [];
@endphp
@section('content')
<x-page-header :title="$order ? 'Recibir la orden #'.$order->number : 'Registrar compra'" subtitle="La mercadería entra a la sucursal de trabajo." :back="route('purchases.index')" />
<form method="POST" action="{{ route('purchases.store') }}" data-once>@csrf
    <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $idempotency) }}">
    @if ($order)<input type="hidden" name="order" value="{{ $order->ulid }}">@endif
    <section class="card mb-3"><div class="card-body"><div class="row">
        @if ($order)<input type="hidden" name="supplier" value="{{ $order->supplier->ulid }}"><div class="col-md-4 mb-3"><span class="form-label d-block">Proveedor</span><strong>{{ $order->supplier->name }}</strong></div>@else<x-select class="col-md-4" name="supplier" label="Proveedor" :options="$suppliers->pluck('name', 'ulid')" placeholder="Elige un proveedor" required />@endif
        <x-field class="col-md-4" name="supplier_document" label="Documento del proveedor" /><x-field class="col-md-4" name="supplier_document_date" type="date" label="Fecha del documento" />
        <x-select class="col-md-3" name="condition" label="Condición" :options="['credit' => 'Crédito', 'cash' => 'Contado']" data-toggles />
        <div class="col-md-3" data-show-when="cash"><x-select name="payment_method" label="Pagado con" :options="$methods->pluck('name', 'ulid')" /></div>
        <x-field class="col-md-3" name="extra_costs" label="Flete y otros gastos" inputmode="decimal" value="0" help="Se reparten en el costo según el valor." /><x-field class="col-md-3" name="notes" label="Notas" />
    </div></div></section>
    <section class="card"><div class="card-body"><x-line-editor :fields="['quantity', 'unit_cost']" :lines="$lines" /><p class="small text-secondary mb-0">Costo unitario sin impuesto. El IVA se calcula aparte.</p></div></section>
    <div class="bs-form-actions"><button class="btn btn-primary">Registrar compra</button></div>
</form>
@endsection
