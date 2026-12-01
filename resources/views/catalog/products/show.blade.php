@extends('layouts.app')
@section('title', $product->name)
@section('content')
<x-page-header :title="$product->name" :subtitle="$product->sku" :back="route('products.index')"><x-slot:actions>
    @if ($product->isStockable()) @can('inventory.view')<a class="btn btn-outline-secondary" href="{{ route('stock.kardex', $product) }}">Kardex</a>@endcan @endif
    @can('catalog.manage')<a class="btn btn-outline-secondary" href="{{ route('products.edit', $product) }}">Editar</a><form method="POST" action="{{ route('products.archive', $product) }}" data-confirm="¿Cambiar el estado de este producto?">@csrf<button class="btn btn-outline-danger">{{ $product->status === 'active' ? 'Archivar' : 'Reactivar' }}</button></form>@endcan
</x-slot:actions></x-page-header>
@if ($product->status !== 'active')<div class="alert alert-secondary">Producto archivado: no se puede vender ni comprar.</div>@endif
<div class="row g-4">
    <div class="col-lg-5"><section class="card mb-3"><div class="card-body"><dl class="bs-dl mb-0">
        <dt>Precio</dt><dd>$@money($product->price, 4)</dd><dt>Impuesto</dt><dd>{{ $product->tax_treatment === 'taxed' ? ($product->tax?->name ?? 'Sin impuesto') : \App\Modules\Catalog\Models\Product::TREATMENTS[$product->tax_treatment] }}</dd>
        <dt>Código de barras</dt><dd>{{ $product->barcode ?? '—' }}</dd><dt>Unidad</dt><dd>{{ $product->unit->name }}</dd><dt>Categoría</dt><dd>{{ $product->category?->name ?? '—' }}</dd><dt>Marca</dt><dd>{{ $product->brand?->name ?? '—' }}</dd>
        @if ($canSeeCosts)<dt>Último costo de compra</dt><dd>$@money($product->reference_cost, 4)</dd>@endif
    </dl></div></section>
    <h2 class="h6">Existencias</h2>
    <x-table :heads="['Sucursal', '>Cantidad', ...($canSeeCosts ? ['>Costo promedio'] : [])]" :rows="$balances" empty="Sin existencias">@foreach ($balances as $b)<tr><td>{{ $b->branch->name }}</td><td class="bs-num">{{ (float) $b->quantity }}</td>@if ($canSeeCosts)<td class="bs-num">@money($b->avg_cost, 4)</td>@endif</tr>@endforeach</x-table></div>
    <div class="col-lg-7">
        <h2 class="h6">Presentaciones</h2>
        <x-table :heads="['Nombre', '>Contiene', 'Código', '>Precio', '']" :rows="$product->presentations" empty="Se vende solo por unidad">@foreach ($product->presentations as $pr)<tr><td>{{ $pr->name }}</td><td class="bs-num">{{ (float) $pr->factor }}</td><td>{{ $pr->barcode ?? '—' }}</td><td class="bs-num">$@money($pr->price)</td><td class="text-end">@if ($pr->status === 'active') @can('catalog.manage')<form method="POST" action="{{ route('presentations.update', $pr) }}" data-confirm="¿Archivar esta presentación?">@csrf @method('PUT')<input type="hidden" name="archive" value="1"><button class="btn btn-sm btn-outline-danger">Archivar</button></form>@endcan @else Archivada @endif</td></tr>@endforeach</x-table>
        @can('catalog.manage')<form method="POST" action="{{ route('presentations.store', $product) }}" class="row g-2 align-items-end my-2" data-once>@csrf<x-field class="col-md-4" name="name" label="Presentación" required /><x-field class="col-md-2" name="factor" label="Contiene" inputmode="decimal" required /><x-field class="col-md-3" name="barcode" label="Código" /><x-field class="col-md-2" name="price" label="Precio" inputmode="decimal" required /><div class="col-md-1 mb-3"><button class="btn btn-primary" aria-label="Agregar presentación">+</button></div></form>@endcan
        <h2 class="h6 mt-3">Historial de precios</h2>
        <x-table :heads="['Fecha (UTC)', 'Presentación', '>Antes', '>Después', 'Usuario']" :rows="$prices" empty="Sin cambios">@foreach ($prices as $h)<tr><td>{{ substr($h->created_at, 0, 16) }}</td><td>{{ $h->presentation_name ?? 'Unidad' }}</td><td class="bs-num">{{ $h->old_price === null ? '—' : \App\Core\Money\Dec::format($h->old_price) }}</td><td class="bs-num">@money($h->new_price)</td><td>{{ $h->user_name ?? 'Sistema' }}</td></tr>@endforeach</x-table>
        @can('inventory.view')<h2 class="h6 mt-3">Últimos movimientos</h2>
        <x-table :heads="['Fecha', 'Tipo', 'Sucursal', '>Cantidad', '>Quedó']" :rows="$movements" empty="Sin movimientos">@foreach ($movements as $m)<tr><td>{{ $m->business_date->format('d/m/Y') }}</td><td>{{ $m->typeLabel() }}</td><td>{{ $m->branch->name }}</td><td class="bs-num">{{ (float) $m->quantity }}</td><td class="bs-num">{{ (float) $m->qty_after }}</td></tr>@endforeach</x-table>@endcan
    </div>
</div>
@endsection
