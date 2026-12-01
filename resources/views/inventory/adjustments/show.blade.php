@extends('layouts.app')
@section('title', 'Ajuste '.$adjustment->number)
@section('content')
<x-page-header :title="$adjustment::KINDS[$adjustment->kind].' #'.$adjustment->number" :subtitle="$adjustment->branch->name.' · '.$adjustment->business_date->format('d/m/Y').' · '.$adjustment->user->name" :back="route('adjustments.index')"><x-slot:actions><button class="btn btn-outline-secondary" data-print>Imprimir</button></x-slot:actions></x-page-header>
<p>Motivo: {{ $adjustment->reason }}</p>
<x-table :heads="['Producto', '>Cantidad', ...(auth()->user()->can('catalog.costs') ? ['>Costo'] : [])]">@foreach ($adjustment->lines as $l)<tr><td>{{ $l->product->name }}</td><td class="bs-num">{{ (float) $l->quantity }} {{ $l->product->unit->code }}</td>@can('catalog.costs')<td class="bs-num">@money($l->unit_cost, 4)</td>@endcan</tr>@endforeach</x-table>
@endsection
