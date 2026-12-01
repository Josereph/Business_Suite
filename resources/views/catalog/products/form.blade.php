@extends('layouts.app')
@section('title', $product->exists ? 'Editar producto' : 'Nuevo producto')
@php
    $by = fn ($list, $id) => $id ? $list->firstWhere('id', $id)?->ulid : null;
    $e = $product->exists;
@endphp
@section('content')
<x-page-header :title="$e ? 'Editar '.$product->name : 'Nuevo producto'" :back="$e ? route('products.show', $product) : route('products.index')" />
<form method="POST" action="{{ $e ? route('products.update', $product) : route('products.store') }}" data-once novalidate>@csrf @if ($e) @method('PUT') @endif
    <section class="card mb-3"><div class="card-body"><div class="row">
        <x-select class="col-md-3" name="type" label="Tipo" :options="['product' => 'Producto', 'service' => 'Servicio']" :selected="$product->type" />
        <x-field class="col-md-3" name="sku" label="SKU" :value="$e ? $product->sku : null" required />
        <x-field class="col-md-6" name="name" label="Nombre" :value="$e ? $product->name : null" required />
        <x-field class="col-md-3" name="barcode" label="Código de barras" :value="$e ? $product->barcode : null" />
        <x-select class="col-md-3" name="unit" label="Unidad" :options="$units->pluck('name', 'ulid')" :selected="$e ? $by($units, $product->unit_id) : $units->firstWhere('code', 'UNI')?->ulid" required />
        <x-select class="col-md-3" name="category" label="Categoría" :options="$categories->pluck('name', 'ulid')" :selected="$e ? $by($categories, $product->category_id) : null" placeholder="Sin categoría" />
        <x-select class="col-md-3" name="brand" label="Marca" :options="$brands->pluck('name', 'ulid')" :selected="$e ? $by($brands, $product->brand_id) : null" placeholder="Sin marca" />
    </div></div></section>
    <section class="card mb-3"><div class="card-body"><div class="row">
        <x-field class="col-md-3" name="price" label="Precio de venta" inputmode="decimal" :value="$e ? $product->price : null" required />
        <x-select class="col-md-3" name="tax_treatment" label="Tratamiento" :options="\App\Modules\Catalog\Models\Product::TREATMENTS" :selected="$product->tax_treatment" />
        <x-select class="col-md-3" name="tax" label="Impuesto" :options="$taxes->pluck('name', 'ulid')" :selected="$e ? $by($taxes, $product->tax_id) : $taxes->firstWhere('is_default', true)?->ulid" placeholder="Ninguno" />
        <div class="col-md-3 pt-4"><div class="form-check"><input class="form-check-input" type="checkbox" id="allow_discount" name="allow_discount" value="1" @checked(old('allow_discount', $product->allow_discount))><label class="form-check-label" for="allow_discount">Permite descuento</label></div>
            <div class="form-check"><input class="form-check-input" type="checkbox" id="track_stock" name="track_stock" value="1" @checked(old('track_stock', $product->track_stock))><label class="form-check-label" for="track_stock">Controla existencias</label></div></div>
        <x-field class="col-md-3" name="min_stock" label="Existencia mínima" inputmode="decimal" :value="$e ? $product->min_stock : null" />
        <x-field class="col-md-3" name="max_stock" label="Existencia máxima" inputmode="decimal" :value="$e ? $product->max_stock : null" />
        <x-field class="col-md-6" name="description" label="Descripción" :value="$e ? $product->description : null" />
        <x-field class="col-12" name="notes" label="Notas internas" :value="$e ? $product->notes : null" />
    </div></div></section>
    <div class="bs-form-actions"><button class="btn btn-primary">Guardar</button></div>
</form>
@endsection
