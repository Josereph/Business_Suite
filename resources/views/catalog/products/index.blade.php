@extends('layouts.app')
@section('title', 'Productos')
@section('content')
<x-page-header title="Productos y servicios"><x-slot:actions>
    <a class="btn btn-outline-secondary" href="{{ route('catalog.setup') }}">Categorías, unidades e impuestos</a>
    @can('catalog.import')<a class="btn btn-outline-secondary" href="{{ route('products.import') }}">Importar</a>@endcan
    @can('catalog.manage')<a class="btn btn-primary" href="{{ route('products.create') }}">Nuevo producto</a>@endcan
</x-slot:actions></x-page-header>
<form method="GET" class="bs-filters">
    <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="Nombre, SKU o código" aria-label="Buscar">
    <select name="category" class="form-select" aria-label="Categoría"><option value="">Todas las categorías</option>@foreach ($categories as $c)<option value="{{ $c->ulid }}" @selected(($filters['category'] ?? '') === $c->ulid)>{{ $c->name }}</option>@endforeach</select>
    <select name="type" class="form-select" aria-label="Tipo"><option value="">Productos y servicios</option><option value="product" @selected(($filters['type'] ?? '') === 'product')>Productos</option><option value="service" @selected(($filters['type'] ?? '') === 'service')>Servicios</option></select>
    <select name="stock" class="form-select" aria-label="Existencia"><option value="">Cualquier existencia</option><option value="low" @selected(($filters['stock'] ?? '') === 'low')>Bajo mínimo</option><option value="out" @selected(($filters['stock'] ?? '') === 'out')>Agotados</option></select>
    <select name="status" class="form-select" aria-label="Estado"><option value="active">Activos</option><option value="archived" @selected(($filters['status'] ?? '') === 'archived')>Archivados</option></select>
    <button class="btn btn-outline-secondary">Filtrar</button>
</form>
<x-table :heads="['SKU', 'Nombre', 'Categoría', 'Impuesto', '>Existencia', '>Precio']" :rows="$products" empty="No hay productos con estos filtros" icon="box-seam">
    @foreach ($products as $p)
        <tr><td class="font-monospace">{{ $p->sku }}</td><td><a class="fw-semibold" href="{{ route('products.show', $p) }}">{{ $p->name }}</a></td><td>{{ $p->category?->name ?? '—' }}</td><td>{{ $p->tax_treatment === 'taxed' ? ($p->tax?->code ?? '—') : \App\Modules\Catalog\Models\Product::TREATMENTS[$p->tax_treatment] }}</td>
            <td class="bs-num">@if ($p->isStockable()) @php $q = (string) ($stock[$p->id] ?? '0'); @endphp <span @class(['text-danger fw-semibold' => $p->min_stock !== null && \App\Core\Money\Dec::cmp($q, $p->min_stock) <= 0])>{{ (float) $q }} {{ $p->unit->code }}</span>@else — @endif</td><td class="bs-num">$@money($p->price)</td></tr>
    @endforeach
</x-table>
@endsection
