@extends('layouts.app')
@section('title', 'Proveedores')
@section('content')
<x-page-header title="Proveedores"><x-slot:actions>@can('suppliers.manage')<a class="btn btn-primary" href="{{ route('suppliers.create') }}">Nuevo proveedor</a>@endcan</x-slot:actions></x-page-header>
<form method="GET" class="bs-filters"><input type="search" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="Nombre, NIT o contacto" aria-label="Buscar"><select name="status" class="form-select" aria-label="Estado"><option value="active">Activos</option><option value="archived" @selected(($filters['status'] ?? '') === 'archived')>Archivados</option></select><button class="btn btn-outline-secondary">Filtrar</button></form>
<x-table :heads="['Proveedor', 'NIT', 'Contacto', '>Plazo', '>Le debemos']" :rows="$suppliers" empty="No hay proveedores" icon="truck">@foreach ($suppliers as $s)<tr><td><a class="fw-semibold" href="{{ route('suppliers.show', $s) }}">{{ $s->name }}</a></td><td>{{ $s->nit ?? '—' }}</td><td>{{ $s->contact_name ?? $s->phone ?? '—' }}</td><td class="bs-num">{{ $s->payment_terms_days }} días</td><td class="bs-num">@money($s->open_balance)</td></tr>@endforeach</x-table>
@endsection
