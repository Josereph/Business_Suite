@extends('layouts.app')
@section('title', 'Cobrar')
@section('content')
<x-page-header :title="'Cobrar a '.$customer->name" subtitle="Si no marcas cuentas, el pago se aplica a las más antiguas. Lo que sobre queda como anticipo." :back="route('receivables.index')" />
<form method="POST" action="{{ route('receivables.store', $customer) }}" data-once>@csrf<input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $idempotency) }}">
    <x-table :heads="['', 'Venta', 'Vence', '>Saldo']" :rows="$open" empty="No debe nada. El cobro quedará como anticipo.">@foreach ($open as $r)<tr><td><input type="checkbox" name="receivables[]" value="{{ $r->ulid }}" aria-label="Aplicar a la venta {{ $r->sale?->displayNumber() }}"></td><td>{{ $r->sale?->displayNumber() }}</td><td>{{ $r->due_date->format('d/m/Y') }}</td><td class="bs-num">@money($r->balance)</td></tr>@endforeach</x-table>
    <section class="card mt-3"><div class="card-body row"><x-field class="col-md-3" name="amount" label="Importe" inputmode="decimal" required /><x-select class="col-md-3" name="method" label="Método" :options="$methods->pluck('name', 'ulid')" required /><x-field class="col-md-3" name="reference" label="Referencia" /><x-field class="col-md-3" name="notes" label="Notas" /></div></section><div class="bs-form-actions"><button class="btn btn-primary">Registrar cobro</button></div>
</form>
@endsection
