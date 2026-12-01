@extends('layouts.app')
@section('title', 'Nueva transferencia')
@section('content')
<x-page-header title="Nueva transferencia" :subtitle="'Sale de '.$from->name" :back="route('transfers.index')" />
@if ($destinations->isEmpty())<x-empty-state icon="shop" title="Necesitas otra sucursal activa" text="Crea una segunda sucursal para transferir mercadería." />@else
<form method="POST" action="{{ route('transfers.store') }}" data-once data-confirm="La mercadería saldrá de esta sucursal. ¿Despachar?">@csrf
    <section class="card mb-3"><div class="card-body"><div class="row"><x-select class="col-md-5" name="to" label="Destino" :options="$destinations->pluck('name', 'ulid')" required /><x-field class="col-md-7" name="notes" label="Notas" /></div></div></section>
    <section class="card"><div class="card-body"><x-line-editor /></div></section>
    <div class="bs-form-actions"><button class="btn btn-primary">Despachar</button></div>
</form>@endif
@endsection
