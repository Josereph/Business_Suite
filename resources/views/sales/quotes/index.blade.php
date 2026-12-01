@extends('layouts.app')
@section('title', 'Cotizaciones')
@section('content')
<x-page-header title="Cotizaciones" subtitle="No afectan inventario ni caja hasta convertirse en venta."><x-slot:actions><a class="btn btn-primary" href="{{ route('quotes.create') }}">Nueva cotización</a></x-slot:actions></x-page-header>
<x-table :heads="['Número', 'Cliente', 'Vence', 'Estado', 'Usuario', '>Total']" :rows="$quotes" empty="No hay cotizaciones" icon="file-earmark-text">
    @foreach ($quotes as $q)<tr><td><a class="fw-semibold" href="{{ route('quotes.show', $q) }}">{{ $q->number }}</a></td><td>{{ $q->customer_name ?? 'Sin nombre' }}</td><td>{{ $q->valid_until->format('d/m/Y') }}</td><td><span class="badge bs-badge-soft">{{ $q->statusLabel() }}</span></td><td>{{ $q->user->name }}</td><td class="bs-num">$@money($q->total)</td></tr>@endforeach
</x-table>
@endsection
