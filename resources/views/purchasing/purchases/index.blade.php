@extends('layouts.app')
@section('title', 'Compras')
@section('content')
<x-page-header title="Compras"><x-slot:actions>@can('purchases.receive')<a class="btn btn-primary" href="{{ route('purchases.create') }}">Registrar compra</a>@endcan</x-slot:actions></x-page-header>
<x-subnav :items="[['purchases.index', 'Compras recibidas', 'purchases.*'], ['purchase-orders.index', 'Órdenes', 'purchase-orders.*']]" />
<form method="GET" class="bs-filters"><input type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Proveedor o documento" aria-label="Buscar"><button class="btn btn-outline-secondary">Filtrar</button></form>
<x-table :heads="['Número', 'Fecha', 'Proveedor', 'Documento', 'Condición', 'Registró', '>Total']" :rows="$purchases" empty="No hay compras" icon="cart-check">@foreach ($purchases as $p)<tr><td><a href="{{ route('purchases.show', $p) }}">{{ $p->number }}</a></td><td>{{ $p->business_date->format('d/m/Y') }}</td><td>{{ $p->supplier->name }}</td><td>{{ $p->supplier_document ?? '—' }}</td><td>{{ $p->condition === 'cash' ? 'Contado' : 'Crédito' }}</td><td>{{ $p->user->name }}</td><td class="bs-num">@money($p->total)</td></tr>@endforeach</x-table>
@endsection
