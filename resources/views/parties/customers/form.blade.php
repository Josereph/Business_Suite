@extends('layouts.app')
@section('title', 'Cliente')
@php $e = $customer->exists; $v = fn ($f) => $e ? $customer->{$f} : null; @endphp
@section('content')
<x-page-header :title="$e ? 'Editar '.$customer->name : 'Nuevo cliente'" :back="$e ? route('customers.show', $customer) : route('customers.index')" />
<form method="POST" action="{{ $e ? route('customers.update', $customer) : route('customers.store') }}" data-once novalidate>@csrf @if ($e) @method('PUT') @endif
    <section class="card mb-3"><div class="card-body"><div class="row">
        <x-select class="col-md-3" name="kind" label="Tipo" :options="['person' => 'Persona', 'company' => 'Empresa']" :selected="$customer->kind" /><x-field class="col-md-5" name="name" label="Nombre o razón social" :value="$v('name')" required /><x-field class="col-md-4" name="trade_name" label="Nombre comercial" :value="$v('trade_name')" />
        <x-select class="col-md-3" name="document_type" label="Documento" :options="\App\Modules\Parties\Models\Customer::DOCUMENT_TYPES" :selected="$v('document_type')" placeholder="Ninguno" /><x-field class="col-md-3" name="document_number" label="Número" :value="$v('document_number')" /><x-field class="col-md-3" name="nit" label="NIT" :value="$v('nit')" /><x-field class="col-md-3" name="nrc" label="NRC" :value="$v('nrc')" />
        <x-field class="col-md-4" name="economic_activity" label="Actividad económica" :value="$v('economic_activity')" /><x-field class="col-md-4" name="email" type="email" label="Correo" :value="$v('email')" /><x-field class="col-md-4" name="phone" type="tel" label="Teléfono" :value="$v('phone')" />
        <x-field class="col-md-6" name="address_line" label="Dirección" :value="$v('address_line')" /><x-field class="col-md-2" name="department_code" label="Departamento" :value="$v('department_code')" /><x-field class="col-md-2" name="municipality_code" label="Municipio" :value="$v('municipality_code')" /><x-field class="col-md-2" name="district_code" label="Distrito" :value="$v('district_code')" />
        <x-field class="col-md-4" name="segment" label="Segmento" :value="$v('segment')" help="Por ejemplo: mayorista, frecuente" /><x-field class="col-md-8" name="notes" label="Observaciones" :value="$v('notes')" />
    </div></div></section>
    {{-- Sin permiso, los valores de crédito viajan sin cambios: el servidor rechaza cualquier modificación. --}}
    <section class="card mb-3"><div class="card-body"><h2 class="h6">Crédito</h2>
        @can('customers.credit')<div class="row"><div class="col-md-4 pt-4"><div class="form-check"><input class="form-check-input" type="checkbox" id="credit_enabled" name="credit_enabled" value="1" @checked(old('credit_enabled', $customer->credit_enabled))><label class="form-check-label" for="credit_enabled">Puede comprar al crédito</label></div></div><x-field class="col-md-4" name="credit_limit" label="Límite" inputmode="decimal" :value="$customer->credit_limit" /><x-field class="col-md-4" name="credit_days" label="Plazo en días" inputmode="numeric" :value="$customer->credit_days" /></div>
        @else<p class="text-secondary mb-0">No tienes permiso para cambiar el crédito.</p>@if ($customer->credit_enabled)<input type="hidden" name="credit_enabled" value="1">@endif<input type="hidden" name="credit_limit" value="{{ $customer->credit_limit }}"><input type="hidden" name="credit_days" value="{{ $customer->credit_days }}">@endcan
    </div></section>
    <div class="bs-form-actions"><button class="btn btn-primary">Guardar</button></div>
</form>
@endsection
