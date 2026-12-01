@extends('layouts.app')
@section('title', 'Configuración del catálogo')
@php
    $tabs = ['category' => 'Categorías', 'brand' => 'Marcas', 'unit' => 'Unidades', 'tax' => 'Impuestos'];
    $list = ['category' => $categories, 'brand' => $brands, 'unit' => $units][$tab] ?? collect();
@endphp
@section('content')
<x-page-header title="Configuración del catálogo" :back="route('products.index')" />
<ul class="nav nav-underline mb-3">@foreach ($tabs as $k => $t)<li class="nav-item"><a @class(['nav-link', 'active' => $tab === $k]) href="{{ route('catalog.setup', ['tab' => $k]) }}">{{ $t }}</a></li>@endforeach</ul>
@if ($tab === 'tax')
    @can('taxes.manage')<form method="POST" action="{{ route('taxes.store') }}" class="row g-2 align-items-end" data-once>@csrf<x-field class="col-md-2" name="code" label="Código" required /><x-field class="col-md-4" name="name" label="Nombre" required /><x-field class="col-md-2" name="rate_percent" label="Tasa %" inputmode="decimal" required /><div class="col-md-2 mb-3"><button class="btn btn-primary">Agregar</button></div></form>@endcan
    <x-table :heads="['Impuesto y tasa']" :rows="$taxes">@foreach ($taxes as $t)<tr><td><form method="POST" action="{{ route('taxes.update', $t->ulid) }}" class="d-flex flex-wrap gap-2 align-items-center" data-confirm="¿Guardar? Los documentos ya emitidos conservan su tasa.">@csrf @method('PUT')<fieldset class="d-flex flex-wrap gap-2 align-items-center" @disabled(auth()->user()->cannot('taxes.manage'))>
        <input name="code" class="form-control w-auto" value="{{ $t->code }}" aria-label="Código"><input name="name" class="form-control w-auto" value="{{ $t->name }}" aria-label="Nombre"><input name="rate_percent" class="form-control w-auto" value="{{ $t->percent() }}" inputmode="decimal" aria-label="Tasa en porcentaje"><label><input type="checkbox" name="is_default" value="1" @checked($t->is_default)> Predeterminado</label><button class="btn btn-sm btn-outline-secondary">Guardar</button></fieldset></form></td></tr>@endforeach</x-table>
    <h2 class="h6 mt-4">Historial de tasas</h2>
    <x-table :heads="['Fecha (UTC)', 'Impuesto', '>Antes', '>Después', 'Usuario']" :rows="$taxHistory" empty="Sin cambios">@foreach ($taxHistory as $h)<tr><td>{{ substr($h->created_at, 0, 16) }}</td><td>{{ $h->code }}</td><td class="bs-num">{{ $h->old_rate ?? '—' }}</td><td class="bs-num">{{ $h->new_rate }}</td><td>{{ $h->user_name ?? 'Sistema' }}</td></tr>@endforeach</x-table>
@else
    @can('catalog.manage')<form method="POST" action="{{ route('catalog.setup.store', $tab) }}" class="row g-2 align-items-end" data-once>@csrf
        @if ($tab === 'unit')<x-field class="col-md-2" name="code" label="Código" required />@endif
        <x-field class="col-md-4" name="name" label="Nombre" required />
        @if ($tab === 'category')<x-select class="col-md-4" name="parent" label="Dentro de" :options="$categories->pluck('name', 'ulid')" placeholder="Categoría principal" />@endif
        @if ($tab === 'unit')<div class="col-md-3 mb-3"><label><input type="checkbox" name="allows_decimals" value="1"> Permite decimales</label></div>@endif
        <div class="col-md-2 mb-3"><button class="btn btn-primary">Agregar</button></div>
    </form>@endcan
    <x-table :heads="['Nombre', 'Estado', '']" :rows="$list" empty="Aún no hay registros">@foreach ($list as $m)<tr><td><form method="POST" action="{{ route('catalog.setup.update', [$tab, $m->ulid]) }}" class="d-flex gap-2">@csrf @method('PUT')<fieldset class="d-flex gap-2 align-items-center" @disabled(auth()->user()->cannot('catalog.manage'))>@if ($tab === 'unit')<input name="code" class="form-control w-auto" value="{{ $m->code }}" aria-label="Código">@endif<input name="name" class="form-control" value="{{ $m->name }}" aria-label="Nombre">@if ($tab === 'category')<input type="hidden" name="parent" value="{{ $m->parent?->ulid }}">@endif @if ($tab === 'unit')<label class="text-nowrap"><input type="checkbox" name="allows_decimals" value="1" @checked($m->allows_decimals)> Decimales</label>@endif<button class="btn btn-sm btn-outline-secondary">Guardar</button></fieldset></form></td><td>{{ $m->status === 'active' ? 'Activo' : 'Archivado' }}</td><td class="text-end">@can('catalog.manage')<form method="POST" action="{{ route('catalog.setup.update', [$tab, $m->ulid]) }}">@csrf @method('PUT')<input type="hidden" name="toggle" value="1"><button class="btn btn-sm btn-link">{{ $m->status === 'active' ? 'Archivar' : 'Reactivar' }}</button></form>@endcan</td></tr>@endforeach</x-table>
@endif
@endsection
