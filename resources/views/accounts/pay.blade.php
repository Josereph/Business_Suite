@extends('layouts.app')
@section('title', 'Pagar')
@section('content')
<x-page-header :title="'Pagar a '.$supplier->name" subtitle="Si no marcas cuentas, el pago se aplica a las más antiguas." :back="route('payables.index')" />
<form method="POST" action="{{ route('payables.store', $supplier) }}" data-once>@csrf<input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $idempotency) }}">
    <x-table :heads="['', 'Compra', 'Vence', '>Saldo']" :rows="$open" empty="No le debes nada a este proveedor">@foreach ($open as $p)<tr><td><input type="checkbox" name="payables[]" value="{{ $p->ulid }}" aria-label="Pagar la compra {{ $p->purchase?->number }}"></td><td>{{ $p->purchase?->number }}</td><td>{{ $p->due_date->format('d/m/Y') }}</td><td class="bs-num">@money($p->balance)</td></tr>@endforeach</x-table>
    @if ($open->isNotEmpty())<section class="card mt-3"><div class="card-body row"><x-field class="col-md-3" name="amount" label="Importe" inputmode="decimal" required /><x-select class="col-md-3" name="method" label="Método" :options="$methods->pluck('name', 'ulid')" required /><x-field class="col-md-3" name="reference" label="Referencia" /><x-field class="col-md-3" name="notes" label="Notas" /></div></section><div class="bs-form-actions"><button class="btn btn-primary">Registrar pago</button></div>@endif
</form>
@endsection
