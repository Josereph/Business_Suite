@props(['fields' => ['quantity'], 'lines' => [], 'stockable' => true])
@php
    // Tras un error de validación se conservan las líneas escritas.
    $old = old('lines');
    if (is_array($old)) {
        $products = \App\Modules\Catalog\Models\Product::query()->whereIn('ulid', array_filter(array_column($old, 'product'), 'is_string'))->get()->keyBy('ulid');
        $lines = [];
        foreach ($old as $l) {
            if (is_string($l['product'] ?? null) && ($p = $products->get($l['product']))) {
                $lines[] = array_filter(\Illuminate\Support\Arr::only($l, $fields), 'is_string') + ['product' => ['ulid' => $p->ulid, 'name' => $p->name, 'sku' => $p->sku]];
            }
        }
    }
    $labels = ['quantity' => 'Cantidad', 'unit_cost' => 'Costo unitario', 'discount' => 'Descuento'];
@endphp
<div data-line-editor data-fields="{{ implode(',', $fields) }}" data-lines="{{ json_encode($lines) }}" data-search-url="{{ route('products.search', $stockable ? ['stockable' => 1] : []) }}">
    <div class="position-relative mb-3">
        <label class="form-label" for="line-search">Agregar producto</label>
        <input id="line-search" type="search" class="form-control" data-search autocomplete="off" placeholder="Nombre, SKU o código de barras">
    </div>
    @error('lines')<div class="alert alert-danger py-2">{{ $message }}</div>@enderror
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th scope="col">Producto</th>@foreach ($fields as $f)<th scope="col" class="bs-col-num text-end">{{ $labels[$f] }}</th>@endforeach<th scope="col"><span class="visually-hidden">Quitar</span></th></tr></thead>
            <tbody></tbody>
        </table>
    </div>
</div>
