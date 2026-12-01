@extends('layouts.app')
@section('title', 'Existencias')
@section('content')
<x-page-header :title="'Existencias en '.$branch->name" :subtitle="$totalValue !== null ? 'Valor al costo promedio: $'.\App\Core\Money\Dec::format($totalValue) : null" />
<x-inventory-nav />
<form method="GET" class="bs-filters">
    <select name="branch" class="form-select" aria-label="Sucursal">@foreach ($branches as $b)<option value="{{ $b->ulid }}" @selected($b->id === $branch->id)>{{ $b->name }}</option>@endforeach</select>
    <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="Nombre, SKU o código" aria-label="Buscar">
    <select name="category" class="form-select" aria-label="Categoría"><option value="">Todas las categorías</option>@foreach ($categories as $c)<option value="{{ $c->ulid }}" @selected(($filters['category'] ?? '') === $c->ulid)>{{ $c->name }}</option>@endforeach</select>
    <select name="level" class="form-select" aria-label="Nivel"><option value="">Todos los niveles</option>@foreach (['low' => 'Bajo mínimo', 'out' => 'Agotados', 'over' => 'Sobre máximo'] as $k => $t)<option value="{{ $k }}" @selected(($filters['level'] ?? '') === $k)>{{ $t }}</option>@endforeach</select>
    <button class="btn btn-outline-secondary">Filtrar</button>
</form>
<x-table :heads="['SKU', 'Producto', '>Existencia', '>Mínimo', ...($canSeeCosts ? ['>Costo promedio', '>Valor'] : []), '']" :rows="$rows" empty="No hay productos con estos filtros" icon="boxes">
    @foreach ($rows as $r)<tr><td class="font-monospace">{{ $r->sku }}</td><td>{{ $r->name }}</td><td @class(['bs-num', 'text-danger fw-semibold' => $r->min_stock !== null && \App\Core\Money\Dec::cmp((string) $r->quantity, (string) $r->min_stock) <= 0])>{{ (float) $r->quantity }} {{ $r->unit }}</td><td class="bs-num">{{ $r->min_stock === null ? '—' : (float) $r->min_stock }}</td>@if ($canSeeCosts)<td class="bs-num">{{ \App\Core\Money\Dec::format((string) $r->avg_cost, 4) }}</td><td class="bs-num">{{ \App\Core\Money\Dec::format(\App\Core\Money\Dec::of((string) $r->quantity)->multipliedBy((string) $r->avg_cost)) }}</td>@endif<td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="{{ route('stock.kardex', [$r->ulid, 'branch' => $branch->ulid]) }}">Kardex</a></td></tr>@endforeach
</x-table>
@endsection
