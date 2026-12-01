@extends('layouts.app')
@section('title', 'Nueva orden de compra')
@section('content')
<x-page-header title="Nueva orden de compra" :back="route('purchase-orders.index')" />
<form method="POST" action="{{ route('purchase-orders.store') }}" data-once>@csrf
    <section class="card mb-3"><div class="card-body"><div class="row"><x-select class="col-md-5" name="supplier" label="Proveedor" :options="$suppliers->pluck('name', 'ulid')" placeholder="Elige un proveedor" required /><x-field class="col-md-3" name="expected_date" type="date" label="Fecha esperada" /><x-field class="col-md-4" name="notes" label="Notas" /></div></div></section>
    <section class="card"><div class="card-body"><x-line-editor :fields="['quantity', 'unit_cost']" /></div></section><div class="bs-form-actions"><button class="btn btn-primary">Crear orden</button></div>
</form>
@endsection
