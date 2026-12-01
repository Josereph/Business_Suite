@extends('layouts.app')
@section('title', 'Transferencias')
@section('content')
<x-page-header title="Transferencias entre sucursales"><x-slot:actions><a class="btn btn-outline-secondary" href="{{ route('transfers.index', ['status' => 'transit']) }}">Solo en tránsito</a>@can('inventory.transfer')<a class="btn btn-primary" href="{{ route('transfers.create') }}">Nueva transferencia</a>@endcan</x-slot:actions></x-page-header>
<x-inventory-nav />
<x-table :heads="['Número', 'Origen', 'Destino', 'Despachó', 'Estado', '>Productos']" :rows="$transfers" empty="No hay transferencias">@foreach ($transfers as $t)<tr><td><a href="{{ route('transfers.show', $t) }}">{{ $t->number }}</a></td><td>{{ $t->fromBranch->name }}</td><td>{{ $t->toBranch->name }}</td><td>{{ $t->dispatcher->name }}</td><td><span class="badge {{ $t->status === 'dispatched' ? 'text-bg-warning' : 'text-bg-success' }}">{{ $t->status === 'dispatched' ? 'En tránsito' : 'Recibida' }}</span></td><td class="bs-num">{{ $t->lines_count }}</td></tr>@endforeach</x-table>
@endsection
