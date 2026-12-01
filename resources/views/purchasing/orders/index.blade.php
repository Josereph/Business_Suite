@extends('layouts.app')
@section('title', 'Órdenes de compra')
@section('content')
<x-page-header title="Órdenes de compra"><x-slot:actions>@can('purchases.manage')<a class="btn btn-primary" href="{{ route('purchase-orders.create') }}">Nueva orden</a>@endcan</x-slot:actions></x-page-header>
<x-subnav :items="[['purchases.index', 'Compras recibidas', 'purchases.*'], ['purchase-orders.index', 'Órdenes', 'purchase-orders.*']]" />
<x-table :heads="['Número', 'Proveedor', 'Sucursal', 'Esperada', 'Estado', '>Total']" :rows="$orders" empty="No hay órdenes" icon="cart">@foreach ($orders as $o)<tr><td><a href="{{ route('purchase-orders.show', $o) }}">{{ $o->number }}</a></td><td>{{ $o->supplier->name }}</td><td>{{ $o->branch->name }}</td><td>{{ $o->expected_date?->format('d/m/Y') ?? '—' }}</td><td>{{ $o::LABELS[$o->status] }}</td><td class="bs-num">@money($o->total)</td></tr>@endforeach</x-table>
@endsection
