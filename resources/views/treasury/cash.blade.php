@extends('layouts.app')
@section('title', 'Mi caja')
@section('content')
<x-page-header title="Mi caja" :subtitle="$session ? $session->pointOfSale->name.' · turno #'.$session->number : 'No tienes un turno abierto.'"><x-slot:actions><a class="btn btn-outline-secondary" href="{{ route('cash.index') }}">Turnos anteriores</a>@if ($session) @can('sales.create')<a class="btn btn-primary" href="{{ route('pos.terminal') }}">Ir a vender</a>@endcan @endif</x-slot:actions></x-page-header>
@if (! $session)
    @php $free = $pointsOfSale->reject(fn ($p) => $busy->has($p->id)); @endphp
    @if ($free->isEmpty())<x-empty-state icon="cash-coin" title="No hay cajas libres en esta sucursal" text="Todas tienen un turno abierto o no hay puntos de venta activos." />@else
    <form method="POST" action="{{ route('cash.open') }}" class="card" data-once>@csrf<div class="card-body row"><x-select class="col-md-5" name="pos" label="Caja" :options="$free->pluck('name', 'ulid')" required /><x-field class="col-md-4" name="opening_amount" label="Fondo inicial" inputmode="decimal" value="0.00" required /><div class="col-md-3 pt-md-4"><button class="btn btn-primary w-100 mt-md-2">Abrir turno</button></div></div></form>@endif
@else
    <div class="row g-3 mb-4"><div class="col-md-4"><div class="bs-stat"><div class="bs-stat__label">Fondo inicial</div><div class="bs-stat__value">$@money($session->opening_amount)</div></div></div><div class="col-md-4"><div class="bs-stat"><div class="bs-stat__label">Efectivo esperado</div><div class="bs-stat__value">$@money($summary['expected_cash'])</div></div></div></div>
    <div class="row g-3 mb-4">
        @can('cash.movements')<div class="col-lg-6"><form method="POST" action="{{ route('cash.movement') }}" class="card h-100" data-once>@csrf<div class="card-body"><h2 class="h6">Ingreso o retiro de efectivo</h2><x-select name="direction" label="Tipo" :options="['out' => 'Retiro', 'in' => 'Ingreso']" /><x-field name="amount" label="Importe" inputmode="decimal" required /><x-field name="description" label="Motivo" required /><button class="btn btn-outline-secondary">Registrar</button></div></form></div>@endcan
        <div class="col-lg-6"><form method="POST" action="{{ route('cash.close') }}" class="card h-100" data-once data-confirm="¿Cerrar la caja? No podrás vender en este turno.">@csrf<div class="card-body"><h2 class="h6">Arqueo y cierre</h2><x-field name="counted_cash" label="Efectivo contado" inputmode="decimal" required /><x-field name="notes" label="Explicación (obligatoria si hay diferencia)" /><button class="btn btn-danger">Cerrar caja</button></div></form></div>
    </div>
    <x-movements :movements="$movements" />
@endif
@endsection
