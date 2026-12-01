@extends('layouts.app')
@section('title', 'Importar productos')
@section('content')
<x-page-header title="Importar productos" subtitle="Primero verás una vista previa. No se guarda nada hasta que confirmes." :back="route('products.index')"><x-slot:actions><a class="btn btn-outline-secondary" href="{{ route('products.import.template') }}">Descargar plantilla</a></x-slot:actions></x-page-header>
<form method="POST" action="{{ route('products.import.preview') }}" enctype="multipart/form-data" class="card mb-3" data-once>@csrf<div class="card-body"><label class="form-label" for="file">Archivo CSV (máximo 5 MB y 5 000 filas)</label><input id="file" type="file" name="file" accept=".csv,text/csv" class="form-control mb-3 @error('file') is-invalid @enderror" required>@error('file')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror<button class="btn btn-primary">Ver vista previa</button></div></form>
@if ($analysis)
    <div @class(['alert', 'alert-success' => $analysis['invalid'] === 0, 'alert-warning' => $analysis['invalid'] > 0])>{{ $analysis['valid'] }} filas válidas y {{ $analysis['invalid'] }} con errores. @if ($analysis['invalid'] > 0) Corrige el archivo y vuelve a cargarlo: no se importa nada mientras haya errores.@endif</div>
    @if ($analysis['invalid'] === 0)<form method="POST" action="{{ route('products.import.store') }}" class="mb-3" data-once>@csrf<button class="btn btn-primary">Confirmar importación</button></form>@endif
    <x-table :heads="['Fila', 'Acción', 'SKU', 'Nombre', '>Precio', 'Errores']" :rows="$analysis['rows']">@foreach (collect($analysis['rows'])->sortByDesc(fn ($r) => count($r['errors']))->take(200) as $r)<tr @class(['table-danger' => $r['errors'] !== []])><td>{{ $r['line'] }}</td><td>{{ $r['action'] }}</td><td>{{ $r['data']['sku'] ?? '' }}</td><td>{{ $r['data']['nombre'] ?? '' }}</td><td class="bs-num">{{ $r['data']['precio'] ?? '' }}</td><td>{{ implode('; ', $r['errors']) }}</td></tr>@endforeach</x-table>
@endif
@endsection
