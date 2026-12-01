@extends('layouts.app')
@section('title', 'Cotización '.$quote->number)
@section('content')
<x-page-header :title="'Cotización '.$quote->number" :subtitle="$quote->statusLabel().' · '.$company->trade_name" :back="route('quotes.index')">
    <x-slot:actions><button class="btn btn-outline-secondary d-print-none" data-print>Imprimir o PDF</button>
        @if ($quote->status === 'open')<a class="btn btn-outline-secondary d-print-none" href="{{ route('quotes.edit', $quote) }}">Editar</a><form method="POST" action="{{ route('quotes.cancel', $quote) }}" class="d-print-none" data-confirm="¿Cancelar esta cotización?">@csrf<button class="btn btn-outline-danger">Cancelar</button></form>@can('sales.create')<a class="btn btn-primary d-print-none" href="{{ route('pos.terminal', ['cotizacion' => $quote->ulid]) }}">Convertir en venta</a>@endcan @endif
    </x-slot:actions>
</x-page-header>
<p>Cliente: <strong>{{ $quote->customer_name ?? 'Sin nombre' }}</strong> · Válida hasta {{ $quote->valid_until->format('d/m/Y') }} · Elaboró {{ $quote->user->name }}@if ($quote->sale) · <a href="{{ route('sales.show', $quote->sale) }}">Venta {{ $quote->sale->displayNumber() }}</a>@endif</p>
<x-table :heads="['Producto', '>Cantidad', '>Precio', '>Descuento', '>IVA', '>Total']">
    @foreach ($quote->items as $i)<tr><td>{{ $i->name }}</td><td class="bs-num">{{ (float) $i->quantity }}</td><td class="bs-num">@money($i->unit_price)</td><td class="bs-num">@money($i->discount)</td><td class="bs-num">@money($i->tax)</td><td class="bs-num">@money($i->total)</td></tr>@endforeach
    <tr class="fw-bold"><td colspan="5">Total</td><td class="bs-num">$@money($quote->total)</td></tr>
</x-table>
<p class="mt-3">{{ $quote->notes }}</p><p class="small text-secondary">Documento informativo. No es un documento fiscal.</p>
@endsection
