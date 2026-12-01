@extends('layouts.app')
@section('title', 'Kardex')
@section('content')
<x-page-header :title="'Kardex: '.$product->name" :subtitle="$branch->name.' · '.$product->unit->name" :back="route('stock.index')"><x-slot:actions><button class="btn btn-outline-secondary" data-print>Imprimir</button></x-slot:actions></x-page-header>
<form method="GET" class="bs-filters d-print-none"><select name="branch" class="form-select" aria-label="Sucursal">@foreach ($branches as $b)<option value="{{ $b->ulid }}" @selected($b->id === $branch->id)>{{ $b->name }}</option>@endforeach</select><x-period :from="$filters['from'] ?? null" :to="$filters['to'] ?? null" /><button class="btn btn-outline-secondary">Filtrar</button></form>
<x-table :heads="['Fecha', 'Movimiento', 'Motivo', 'Usuario', '>Cantidad', '>Antes', '>Después', ...($canSeeCosts ? ['>Costo', '>Promedio'] : [])]" :rows="$movements" empty="Sin movimientos">
    @foreach ($movements as $m)<tr><td>{{ $m->created_at->setTimezone(\App\Core\Support\BusinessDate::timezone())->format('d/m/Y H:i') }}</td><td>{{ $m->typeLabel() }}</td><td>{{ $m->reason }}</td><td>{{ $m->user?->name ?? 'Sistema' }}</td><td @class(['bs-num', 'text-success' => ! str_starts_with($m->quantity, '-'), 'text-danger' => str_starts_with($m->quantity, '-')])>{{ (float) $m->quantity }}</td><td class="bs-num">{{ (float) $m->qty_before }}</td><td class="bs-num">{{ (float) $m->qty_after }}</td>@if ($canSeeCosts)<td class="bs-num">@money($m->unit_cost, 4)</td><td class="bs-num">@money($m->avg_cost_after, 4)</td>@endif</tr>@endforeach
</x-table>
@endsection
