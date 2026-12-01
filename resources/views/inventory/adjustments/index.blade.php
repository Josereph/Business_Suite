@extends('layouts.app')
@section('title', 'Ajustes')
@section('content')
<x-page-header title="Ajustes y mermas"><x-slot:actions>@can('inventory.adjust')<a class="btn btn-primary" href="{{ route('adjustments.create') }}">Nuevo ajuste</a>@endcan</x-slot:actions></x-page-header>
<x-inventory-nav />
<x-table :heads="['Número', 'Fecha', 'Tipo', 'Sucursal', 'Motivo', 'Usuario', '>Productos']" :rows="$adjustments" empty="No hay ajustes">@foreach ($adjustments as $a)<tr><td><a href="{{ route('adjustments.show', $a) }}">{{ $a->number }}</a></td><td>{{ $a->business_date->format('d/m/Y') }}</td><td>{{ $a::KINDS[$a->kind] }}</td><td>{{ $a->branch->name }}</td><td>{{ $a->reason }}</td><td>{{ $a->user->name }}</td><td class="bs-num">{{ $a->lines_count }}</td></tr>@endforeach</x-table>
@endsection
