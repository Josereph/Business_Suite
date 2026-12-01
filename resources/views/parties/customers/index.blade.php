@extends('layouts.app')
@section('title', 'Clientes')
@section('content')
<x-page-header title="Clientes"><x-slot:actions>@can('customers.manage')<a class="btn btn-primary" href="{{ route('customers.create') }}">Nuevo cliente</a>@endcan</x-slot:actions></x-page-header>
<form method="GET" class="bs-filters"><input type="search" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="Nombre, documento, teléfono o correo" aria-label="Buscar">
    <select name="segment" class="form-select" aria-label="Segmento"><option value="">Todos los segmentos</option>@foreach ($segments as $s)<option @selected(($filters['segment'] ?? '') === $s)>{{ $s }}</option>@endforeach</select>
    <select name="credit" class="form-select" aria-label="Crédito"><option value="">Crédito: todos</option><option value="enabled" @selected(($filters['credit'] ?? '') === 'enabled')>Con crédito</option><option value="with_balance" @selected(($filters['credit'] ?? '') === 'with_balance')>Con saldo pendiente</option></select>
    <select name="status" class="form-select" aria-label="Estado"><option value="active">Activos</option><option value="archived" @selected(($filters['status'] ?? '') === 'archived')>Archivados</option></select><button class="btn btn-outline-secondary">Filtrar</button></form>
<x-table :heads="['Cliente', 'Documento', 'Contacto', 'Segmento', '>Límite', '>Saldo']" :rows="$customers" empty="No hay clientes con estos filtros" icon="person-vcard">
    @foreach ($customers as $c)<tr><td><a class="fw-semibold" href="{{ route('customers.show', $c) }}">{{ $c->name }}</a></td><td>{{ $c->displayDocument() ?? '—' }}</td><td>{{ $c->phone ?? $c->email ?? '—' }}</td><td>{{ $c->segment ?? '—' }}</td><td class="bs-num">{{ $c->credit_enabled ? \App\Core\Money\Dec::format($c->credit_limit) : '—' }}</td><td class="bs-num">@money($c->open_balance)</td></tr>@endforeach
</x-table>
@endsection
