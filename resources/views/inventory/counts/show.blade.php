@extends('layouts.app')
@section('title', 'Conteo '.$count->number)
@php $open = $count->status === 'open'; @endphp
@section('content')
<x-page-header :title="'Conteo #'.$count->number" :subtitle="$count->branch->name.' · '.$count->creator->name" :back="route('counts.index')"><x-slot:actions><button class="btn btn-outline-secondary" data-print>Imprimir hoja</button></x-slot:actions></x-page-header>
<form method="POST" action="{{ route('counts.save', $count) }}">@csrf @method('PUT')
    <x-table :heads="['SKU', 'Producto', $open ? '>Sistema ahora' : '>Sistema', '>Contado', '>Diferencia']">@foreach ($count->lines as $l)<tr><td class="font-monospace">{{ $l->product->sku }}</td><td>{{ $l->product->name }}</td><td class="bs-num">{{ $open ? (float) $system[$l->id] : ($l->system_quantity === null ? '—' : (float) $l->system_quantity) }}</td><td class="bs-num">@if ($open && auth()->user()->can('inventory.count'))<input class="form-control text-end" inputmode="decimal" name="counted[{{ $l->id }}]" value="{{ $l->counted_quantity === null ? '' : (float) $l->counted_quantity }}" aria-label="Contado de {{ $l->product->name }}">@else{{ $l->counted_quantity === null ? '—' : (float) $l->counted_quantity }}@endif</td><td class="bs-num">{{ $l->difference === null ? '—' : (float) $l->difference }}</td></tr>@endforeach</x-table>
    @if ($open) @can('inventory.count')<div class="bs-form-actions"><button class="btn btn-outline-danger" name="action" value="cancel">Cancelar conteo</button><button class="btn btn-outline-secondary" name="action" value="save">Guardar</button>@can('inventory.count.approve')<input class="form-control w-auto" name="reason" value="Conteo físico" aria-label="Motivo" maxlength="150"><button class="btn btn-primary" name="action" value="approve">Aprobar y ajustar</button>@endcan</div>@endcan @endif
</form>
@endsection
