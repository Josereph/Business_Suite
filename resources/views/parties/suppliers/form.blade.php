@extends('layouts.app')
@section('title', 'Proveedor')
@php $e = $supplier->exists; $v = fn ($f) => $e ? $supplier->{$f} : null; @endphp
@section('content')
<x-page-header :title="$e ? 'Editar '.$supplier->name : 'Nuevo proveedor'" :back="$e ? route('suppliers.show', $supplier) : route('suppliers.index')" />
<form method="POST" action="{{ $e ? route('suppliers.update', $supplier) : route('suppliers.store') }}" data-once novalidate>@csrf @if ($e) @method('PUT') @endif
    <section class="card"><div class="card-body"><div class="row">
        <x-field class="col-md-6" name="name" label="Nombre o razón social" :value="$v('name')" required /><x-field class="col-md-6" name="trade_name" label="Nombre comercial" :value="$v('trade_name')" />
        <x-field class="col-md-3" name="nit" label="NIT" :value="$v('nit')" /><x-field class="col-md-3" name="nrc" label="NRC" :value="$v('nrc')" /><x-field class="col-md-4" name="contact_name" label="Contacto" :value="$v('contact_name')" /><x-field class="col-md-2" name="payment_terms_days" label="Plazo (días)" inputmode="numeric" :value="$supplier->payment_terms_days" />
        <x-field class="col-md-6" name="email" type="email" label="Correo" :value="$v('email')" /><x-field class="col-md-6" name="phone" type="tel" label="Teléfono" :value="$v('phone')" />
        <x-field class="col-md-6" name="address_line" label="Dirección" :value="$v('address_line')" /><x-field class="col-md-2" name="department_code" label="Departamento" :value="$v('department_code')" /><x-field class="col-md-2" name="municipality_code" label="Municipio" :value="$v('municipality_code')" /><x-field class="col-md-2" name="district_code" label="Distrito" :value="$v('district_code')" />
        <x-field class="col-12" name="notes" label="Observaciones" :value="$v('notes')" />
    </div></div></section><div class="bs-form-actions"><button class="btn btn-primary">Guardar</button></div>
</form>
@endsection
