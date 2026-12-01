@extends('layouts.app')
@section('title', 'Cotización')
@php
    $lines = $quote->exists ? $quote->items->map(fn ($i) => ['product' => ['ulid' => $i->product->ulid, 'name' => $i->name, 'sku' => $i->product->sku], 'quantity' => (string) (float) $i->quantity, 'discount' => $i->discount])->all() : [];
    $fields = auth()->user()->can('sales.discount') ? ['quantity', 'discount'] : ['quantity'];
    $customer = $quote->exists ? $quote->customer : null;
@endphp
@section('content')
<x-page-header :title="$quote->exists ? 'Editar cotización '.$quote->number : 'Nueva cotización'" :back="route('quotes.index')" />
<form method="POST" action="{{ $quote->exists ? route('quotes.update', $quote) : route('quotes.store') }}" data-once>@csrf @if ($quote->exists) @method('PUT') @endif
    <section class="card mb-3"><div class="card-body"><div class="row">
        <div class="col-md-5 mb-3 position-relative" data-picker data-search-url="{{ route('customers.search') }}"><label class="form-label" for="q-customer">Cliente registrado</label><input type="hidden" name="customer" value="{{ old('customer', $customer?->ulid) }}"><input id="q-customer" type="search" class="form-control" data-search autocomplete="off" value="{{ $customer?->name }}" placeholder="Buscar cliente"></div>
        <x-field class="col-md-4" name="customer_name" label="O nombre libre" :value="$quote->exists && ! $customer ? $quote->customer_name : null" />
        <x-field class="col-md-3" name="valid_until" label="Válida hasta" type="date" :value="$quote->valid_until->format('Y-m-d')" required />
        <x-field class="col-12" name="notes" label="Notas" :value="$quote->exists ? $quote->notes : null" />
    </div></div></section>
    <section class="card"><div class="card-body"><x-line-editor :fields="$fields" :lines="$lines" :stockable="false" /><p class="small text-secondary mb-0">Los precios e impuestos se toman del catálogo al guardar.</p></div></section>
    <div class="bs-form-actions"><button class="btn btn-primary">Guardar cotización</button></div>
</form>
@endsection
