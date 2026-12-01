@extends('layouts.app')
@section('title', $customer->name)
@section('content')
<x-page-header :title="$customer->name" :subtitle="$customer->displayDocument()" :back="route('customers.index')"><x-slot:actions>
    <button class="btn btn-outline-secondary" data-print>Imprimir estado de cuenta</button>
    @can('receivables.collect')<a class="btn btn-primary" href="{{ route('receivables.collect', $customer) }}">Cobrar</a>@endcan
    @can('customers.manage')<a class="btn btn-outline-secondary" href="{{ route('customers.edit', $customer) }}">Editar</a><form method="POST" action="{{ route('customers.archive', $customer) }}" data-confirm="¿Cambiar el estado de este cliente?">@csrf<button class="btn btn-outline-danger">{{ $customer->status === 'active' ? 'Archivar' : 'Reactivar' }}</button></form>@endcan
</x-slot:actions></x-page-header>
<div class="row g-3 mb-4">
    @foreach ([['Debe', $aging['total']], ['Vencido', \App\Core\Money\Dec::money(\App\Core\Money\Dec::of($aging['total'])->minus($aging['current']))], ['Límite de crédito', $customer->credit_enabled ? $customer->credit_limit : '0'], ['Comprado en total', $stats['total']]] as [$l, $val])<div class="col-6 col-lg-3"><div class="bs-stat"><div class="bs-stat__label">{{ $l }}</div><div class="bs-stat__value">$@money($val)</div></div></div>@endforeach
</div>
<h2 class="h6">Cuentas por cobrar</h2>
<x-table :heads="['Emitida', 'Vence', 'Venta', 'Estado', '>Original', '>Saldo']" :rows="$receivables" empty="Sin cuentas">@foreach ($receivables as $r)<tr><td>{{ $r->issue_date->format('d/m/Y') }}</td><td>{{ $r->due_date->format('d/m/Y') }}@if ($r->daysOverdue() > 0)<span class="badge text-bg-danger ms-1">{{ $r->daysOverdue() }} días</span>@endif</td><td>@if ($r->sale)<a href="{{ route('sales.show', $r->sale) }}">{{ $r->sale->displayNumber() }}</a>@endif</td><td>{{ ['open' => 'Pendiente', 'paid' => 'Pagada', 'cancelled' => 'Cancelada'][$r->status] }}</td><td class="bs-num">@money($r->original_amount)</td><td class="bs-num">@money($r->balance)</td></tr>@endforeach</x-table>
<div class="row g-4 mt-1">
    <div class="col-lg-6"><h2 class="h6">Cobros</h2><x-table :heads="['Recibo', 'Fecha', 'Método', '>Importe']" :rows="$payments" empty="Sin cobros">@foreach ($payments as $p)<tr><td>{{ $p->number }}</td><td>{{ $p->business_date->format('d/m/Y') }}</td><td>{{ $p->paymentMethod->name }}</td><td class="bs-num">@money($p->amount)</td></tr>@endforeach</x-table></div>
    <div class="col-lg-6"><h2 class="h6">Ventas ({{ $stats['count'] }})</h2><x-table :heads="['Número', 'Fecha', '>Total']" :rows="$sales" empty="Sin ventas">@foreach ($sales as $s)<tr><td><a href="{{ route('sales.show', $s) }}">{{ $s->displayNumber() }}</a></td><td>{{ $s->business_date->format('d/m/Y') }}@if ($s->isVoided()) (anulada)@endif</td><td class="bs-num">@money($s->total)</td></tr>@endforeach</x-table></div>
</div>
<section class="card mt-4 d-print-none"><div class="card-body"><h2 class="h6">Seguimiento</h2>
    @can('customers.manage')<form method="POST" action="{{ route('customers.note', $customer) }}" class="mb-3" data-once>@csrf<label class="visually-hidden" for="note">Nota</label><textarea id="note" name="body" class="form-control mb-2" required maxlength="2000" placeholder="Llamada, acuerdo, preferencia…"></textarea><button class="btn btn-outline-secondary btn-sm">Agregar nota</button></form>@endcan
    @foreach ($customer->customerNotes as $n)<div class="border-top py-2">{{ $n->body }}<div class="small text-secondary">{{ $n->user?->name }} · {{ $n->created_at->setTimezone(\App\Core\Support\BusinessDate::timezone())->format('d/m/Y H:i') }}</div></div>@endforeach
</div></section>
@endsection
