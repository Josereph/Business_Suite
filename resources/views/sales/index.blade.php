@extends('layouts.app')
@section('title', 'Ventas')
@section('content')
<x-page-header title="Ventas" :subtitle="$summary->n.' ventas completadas por $'.\App\Core\Money\Dec::format((string) $summary->getAttribute('total')).' con estos filtros.'">
    <x-slot:actions><a class="btn btn-outline-secondary" href="{{ route('sales.returns') }}">Devoluciones</a>@can('sales.create')<a class="btn btn-primary" href="{{ route('pos.terminal') }}">Nueva venta</a>@endcan</x-slot:actions>
</x-page-header>
<form method="GET" class="bs-filters">
    <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="Número o cliente" aria-label="Número o cliente">
    <x-period :from="$filters['from'] ?? null" :to="$filters['to'] ?? null" />
    <select name="status" class="form-select" aria-label="Estado"><option value="">Todos los estados</option><option value="completed" @selected(($filters['status'] ?? '') === 'completed')>Completadas</option><option value="voided" @selected(($filters['status'] ?? '') === 'voided')>Anuladas</option></select>
    <select name="method" class="form-select" aria-label="Método de pago"><option value="">Todos los pagos</option>@foreach ($methods as $m)<option value="{{ $m->ulid }}" @selected(($filters['method'] ?? '') === $m->ulid)>{{ $m->name }}</option>@endforeach</select>
    <button class="btn btn-outline-secondary">Filtrar</button>
</form>
<x-table :heads="['Número', 'Fecha', 'Cliente', 'Sucursal', 'Atendió', 'Estado', '>Total']" :rows="$sales" empty="No hay ventas con estos filtros" icon="receipt">
    @foreach ($sales as $s)
        <tr><td><a href="{{ route('sales.show', $s) }}" class="fw-semibold">{{ $s->displayNumber() }}</a></td><td>{{ $s->business_date->format('d/m/Y') }}</td><td>{{ $s->customer_name ?? 'Consumidor final' }}</td><td>{{ $s->branch->name }}</td><td>{{ $s->user->name }}</td>
            <td>@if ($s->isVoided())<span class="badge text-bg-danger">Anulada</span>@elseif (! \App\Core\Money\Dec::isZero($s->credit_amount))<span class="badge text-bg-warning">Crédito</span>@else<span class="badge text-bg-success">Pagada</span>@endif</td><td class="bs-num">$@money($s->total)</td></tr>
    @endforeach
</x-table>
@endsection
