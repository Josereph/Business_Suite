@extends('layouts.app')
@section('title', 'Nuevo ajuste')
@section('content')
<x-page-header title="Nuevo ajuste" subtitle="Afecta la sucursal de trabajo." :back="route('adjustments.index')" />
<form method="POST" action="{{ route('adjustments.store') }}" data-once data-confirm="El ajuste no se puede editar después. ¿Registrarlo?">@csrf
    <section class="card mb-3"><div class="card-body"><div class="row"><x-select class="col-md-4" name="kind" label="Tipo" :options="['entry' => 'Entrada (requiere costo)', 'exit' => 'Salida', 'waste' => 'Merma']" /><x-field class="col-md-8" name="reason" label="Motivo" required maxlength="255" /></div></div></section>
    <section class="card"><div class="card-body"><x-line-editor :fields="['quantity', 'unit_cost']" /><p class="small text-secondary mb-0">En salidas y mermas se usa el costo promedio: el costo escrito se ignora.</p></div></section>
    <div class="bs-form-actions"><button class="btn btn-primary">Registrar ajuste</button></div>
</form>
@endsection
