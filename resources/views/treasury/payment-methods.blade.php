@extends('layouts.app')
@section('title', 'Métodos de pago')
@section('content')
<x-page-header title="Métodos de pago" subtitle="Solo el efectivo se cuenta en el arqueo de caja." />
<form method="POST" action="{{ route('payment-methods.store') }}" class="row g-2 align-items-end" data-once>@csrf<x-field class="col-md-2" name="code" label="Código" required /><x-field class="col-md-4" name="name" label="Nombre" required /><x-select class="col-md-2" name="kind" label="Tipo" :options="\App\Modules\Treasury\Models\PaymentMethod::KINDS" /><div class="col-md-2 mb-3"><label><input type="checkbox" name="requires_reference" value="1"> Pide referencia</label></div><div class="col-md-2 mb-3"><button class="btn btn-primary">Agregar</button></div></form>
<x-table :heads="['Nombre', 'Tipo', 'Referencia', 'Estado', '']" :rows="$methods">@foreach ($methods as $m)<tr><td>{{ $m->name }}</td><td>{{ $m::KINDS[$m->kind] }}</td><td>{{ $m->requires_reference ? 'Obligatoria' : 'No' }}</td><td>{{ $m->is_active ? 'Activo' : 'Inactivo' }}</td><td class="text-end"><form method="POST" action="{{ route('payment-methods.toggle', $m) }}">@csrf<button class="btn btn-sm btn-outline-secondary">{{ $m->is_active ? 'Desactivar' : 'Activar' }}</button></form></td></tr>@endforeach</x-table>
@endsection
