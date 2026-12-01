@extends('layouts.app')
@section('title', 'Conteos físicos')
@section('content')
<x-page-header title="Conteos físicos" subtitle="La diferencia se calcula al aprobar, con la existencia de ese momento." />
<x-inventory-nav />
@can('inventory.count')<form method="POST" action="{{ route('counts.store') }}" class="card mb-3" data-once>@csrf<div class="card-body">
    <div class="row"><x-select class="col-md-4" name="scope" label="Qué contar" :options="['all' => 'Todos los productos', 'selected' => 'Solo los que elija']" data-toggles /><x-field class="col-md-8" name="notes" label="Notas" /></div>
    <div data-show-when="selected"><x-line-editor /></div><button class="btn btn-primary">Abrir conteo</button>
</div></form>@endcan
<x-table :heads="['Número', 'Sucursal', 'Abrió', 'Estado', '>Productos']" :rows="$counts" empty="No hay conteos">@foreach ($counts as $c)<tr><td><a href="{{ route('counts.show', $c) }}">{{ $c->number }}</a></td><td>{{ $c->branch->name }}</td><td>{{ $c->creator->name }}</td><td>{{ ['open' => 'Abierto', 'approved' => 'Aprobado', 'cancelled' => 'Cancelado'][$c->status] }}</td><td class="bs-num">{{ $c->lines_count }}</td></tr>@endforeach</x-table>
@endsection
