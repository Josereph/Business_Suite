@extends('layouts.app')
@section('title', 'Recibo '.$payment->number)
@section('content')
<x-page-header :title="'Recibo de cobro #'.$payment->number" :subtitle="$company->trade_name.' · '.$payment->business_date->format('d/m/Y').' · '.$payment->user->name" :back="route('receivables.index')"><x-slot:actions><button class="btn btn-outline-secondary" data-print>Imprimir</button></x-slot:actions></x-page-header>
<p>Recibimos de <strong>{{ $payment->customer->name }}</strong> la cantidad de <strong>$@money($payment->amount)</strong> ({{ $payment->paymentMethod->name }}@if ($payment->reference), referencia {{ $payment->reference }}@endif).</p>
<x-table :heads="['Aplicado a la venta', '>Importe', '>Saldo actual']" :rows="$payment->allocations" empty="Sin aplicar">@foreach ($payment->allocations as $a)<tr><td>{{ $a->receivable->sale?->displayNumber() }}</td><td class="bs-num">@money($a->amount)</td><td class="bs-num">@money($a->receivable->balance)</td></tr>@endforeach</x-table>
@if (! \App\Core\Money\Dec::isZero($payment->unapplied_amount))<p class="mt-3">Anticipo a favor del cliente: $@money($payment->unapplied_amount)</p>@endif
<p class="small text-secondary mt-3">Comprobante interno. No es un documento fiscal.</p>
@endsection
