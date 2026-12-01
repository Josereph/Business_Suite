@extends('layouts.app')
@section('title', 'Turno '.$session->number)
@section('content')
<x-page-header :title="'Turno #'.$session->number.' · '.$session->pointOfSale->name" :subtitle="$session->branch->name.' · '.$session->opener->name.' · '.$session->business_date->format('d/m/Y')" :back="route('cash.index')"><x-slot:actions><button class="btn btn-outline-secondary" data-print>Imprimir resumen</button></x-slot:actions></x-page-header>
<div class="row g-4"><div class="col-lg-4"><section class="card"><div class="card-body"><dl class="bs-dl mb-0"><dt>Fondo inicial</dt><dd class="bs-num">@money($session->opening_amount)</dd><dt>Efectivo esperado</dt><dd class="bs-num">@money($session->expected_cash ?? $summary['expected_cash'])</dd>@if (! $session->isOpen())<dt>Contado</dt><dd class="bs-num">@money($session->counted_cash)</dd><dt>Diferencia</dt><dd class="bs-num">@money($session->difference)</dd><dt>Cerró</dt><dd>{{ $session->closer?->name }}</dd><dt>Nota</dt><dd>{{ $session->closing_notes ?? '—' }}</dd>@endif</dl></div></section></div>
<div class="col-lg-8"><x-table :heads="['Método', '>Entradas', '>Salidas']" :rows="$summary['by_method']" empty="Sin movimientos">@foreach ($summary['by_method'] as $m)<tr><td>{{ $m['name'] }}</td><td class="bs-num">@money($m['in'])</td><td class="bs-num">@money($m['out'])</td></tr>@endforeach</x-table></div></div>
<h2 class="h6 mt-4">Movimientos</h2><x-movements :movements="$movements" />
@endsection
