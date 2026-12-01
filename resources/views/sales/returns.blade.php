@extends('layouts.app')
@section('title', 'Devoluciones')
@section('content')
<x-page-header title="Devoluciones de clientes" :back="route('sales.index')" />
<x-table :heads="['Número', 'Fecha', 'Venta', 'Motivo', 'Usuario', '>Efectivo', '>A su deuda', '>Total']" :rows="$returns" empty="No hay devoluciones" icon="arrow-return-left">
    @foreach ($returns as $r)<tr><td>{{ $r->number }}</td><td>{{ $r->business_date->format('d/m/Y') }}</td><td><a href="{{ route('sales.show', $r->sale) }}">{{ $r->sale->displayNumber() }}</a></td><td>{{ $r->reason }}</td><td>{{ $r->user->name }}</td><td class="bs-num">@money($r->refunded_amount)</td><td class="bs-num">@money($r->credited_amount)</td><td class="bs-num">@money($r->total)</td></tr>@endforeach
</x-table>
@endsection
