@extends('layouts.app')
@section('title', 'Turnos de caja')
@section('content')
<x-page-header title="Turnos de caja" :back="route('cash.mine')" />
<x-table :heads="['Turno', 'Fecha', 'Sucursal', 'Caja', 'Abrió', 'Estado', '>Esperado', '>Contado', '>Diferencia']" :rows="$sessions" empty="No hay turnos">@foreach ($sessions as $s)<tr><td><a href="{{ route('cash.show', $s) }}">{{ $s->number }}</a></td><td>{{ $s->business_date->format('d/m/Y') }}</td><td>{{ $s->branch->name }}</td><td>{{ $s->pointOfSale->name }}</td><td>{{ $s->opener->name }}</td><td>{{ $s->isOpen() ? 'Abierto' : 'Cerrado' }}</td><td class="bs-num">{{ $s->expected_cash === null ? '—' : \App\Core\Money\Dec::format($s->expected_cash) }}</td><td class="bs-num">{{ $s->counted_cash === null ? '—' : \App\Core\Money\Dec::format($s->counted_cash) }}</td><td class="bs-num">{{ $s->difference === null ? '—' : \App\Core\Money\Dec::format($s->difference) }}</td></tr>@endforeach</x-table>
@endsection
