@extends('layouts.app')
@section('title', $supplier->name)
@section('content')
<x-page-header :title="$supplier->name" :subtitle="$supplier->nit ? 'NIT '.$supplier->nit : null" :back="route('suppliers.index')"><x-slot:actions>
    <button class="btn btn-outline-secondary" data-print>Imprimir</button>@can('payables.pay')<a class="btn btn-primary" href="{{ route('payables.pay', $supplier) }}">Pagar</a>@endcan
    @can('suppliers.manage')<a class="btn btn-outline-secondary" href="{{ route('suppliers.edit', $supplier) }}">Editar</a><form method="POST" action="{{ route('suppliers.archive', $supplier) }}" data-confirm="¿Cambiar el estado de este proveedor?">@csrf<button class="btn btn-outline-danger">{{ $supplier->status === 'active' ? 'Archivar' : 'Reactivar' }}</button></form>@endcan
</x-slot:actions></x-page-header>
<p>{{ $supplier->contact_name }} {{ $supplier->phone }} {{ $supplier->email }} · Plazo: {{ $supplier->payment_terms_days }} días</p>
<h2 class="h6">Cuentas por pagar</h2>
<x-table :heads="['Emitida', 'Vence', 'Compra', 'Estado', '>Original', '>Saldo']" :rows="$payables" empty="Sin cuentas">@foreach ($payables as $p)<tr><td>{{ $p->issue_date->format('d/m/Y') }}</td><td>{{ $p->due_date->format('d/m/Y') }}</td><td>@if ($p->purchase)<a href="{{ route('purchases.show', $p->purchase) }}">{{ $p->purchase->number }}</a>@endif</td><td>{{ ['open' => 'Pendiente', 'paid' => 'Pagada', 'cancelled' => 'Cancelada'][$p->status] }}</td><td class="bs-num">@money($p->original_amount)</td><td class="bs-num">@money($p->balance)</td></tr>@endforeach</x-table>
<div class="row g-4 mt-1"><div class="col-lg-6"><h2 class="h6">Compras</h2><x-table :heads="['Número', 'Documento', 'Fecha', '>Total']" :rows="$purchases" empty="Sin compras">@foreach ($purchases as $p)<tr><td><a href="{{ route('purchases.show', $p) }}">{{ $p->number }}</a></td><td>{{ $p->supplier_document ?? '—' }}</td><td>{{ $p->business_date->format('d/m/Y') }}</td><td class="bs-num">@money($p->total)</td></tr>@endforeach</x-table></div>
<div class="col-lg-6"><h2 class="h6">Pagos</h2><x-table :heads="['Número', 'Fecha', 'Método', '>Importe']" :rows="$payments" empty="Sin pagos">@foreach ($payments as $p)<tr><td>{{ $p->number }}</td><td>{{ $p->business_date->format('d/m/Y') }}</td><td>{{ $p->paymentMethod->name }}</td><td class="bs-num">@money($p->amount)</td></tr>@endforeach</x-table></div></div>
@endsection
