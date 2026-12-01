@extends('layouts.app')
@section('title', 'Transferencia '.$transfer->number)
@section('content')
<x-page-header :title="'Transferencia #'.$transfer->number" :subtitle="$transfer->fromBranch->name.' → '.$transfer->toBranch->name.' · despachó '.$transfer->dispatcher->name.($transfer->receiver ? ' · recibió '.$transfer->receiver->name : '')" :back="route('transfers.index')"><x-slot:actions><button class="btn btn-outline-secondary" data-print>Imprimir</button></x-slot:actions></x-page-header>
@if ($transfer->notes)<p>{{ $transfer->notes }}</p>@endif
@php $receive = $canReceive && auth()->user()->can('inventory.transfer'); @endphp
<form method="POST" action="{{ route('transfers.receive', $transfer) }}" data-once>@csrf
    <x-table :heads="['Producto', '>Despachado', '>Recibido', '>Diferencia']">@foreach ($transfer->lines as $l)<tr><td>{{ $l->product->name }}</td><td class="bs-num">{{ (float) $l->quantity }} {{ $l->product->unit->code }}</td><td class="bs-num">@if ($receive)<input class="form-control text-end" inputmode="decimal" name="received[{{ $l->id }}]" value="{{ (float) $l->quantity }}" aria-label="Recibido de {{ $l->product->name }}">@else{{ $l->received_quantity === null ? '—' : (float) $l->received_quantity }}@endif</td><td class="bs-num">{{ $l->received_quantity === null ? '—' : (float) (string) \App\Core\Money\Dec::of($l->received_quantity)->minus($l->quantity) }}</td></tr>@endforeach</x-table>
    @if ($receive)<div class="mt-3"><x-field name="notes" label="Observaciones de la recepción" /><button class="btn btn-primary">Recibir</button></div>@endif
</form>
@endsection
