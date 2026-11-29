@extends('layouts.app')
@section('title', 'Empresa')

@section('content')
<x-page-header title="Datos de la empresa" subtitle="Los documentos ya emitidos conservan los datos vigentes al momento de emitirlos." />

@php $canEdit = auth()->user()->can('company.update'); @endphp
<form method="POST" action="{{ route('company.update') }}" data-once novalidate>
    @csrf @method('PUT')
    <fieldset @disabled(! $canEdit)>
        <div class="row g-4">
            <div class="col-lg-6">
                <section class="card h-100"><div class="card-body">
                    <h2 class="h6 mb-3">Identificación</h2>
                    <x-field name="trade_name" label="Nombre comercial" :value="$company->trade_name" required />
                    <x-field name="legal_name" label="Razón social" :value="$company->legal_name" />
                    <div class="row">
                        <x-field class="col-sm-7" name="nit" label="NIT" :value="$company->nit" inputmode="numeric" help="14 dígitos, sin guiones." />
                        <x-field class="col-sm-5" name="nrc" label="NRC" :value="$company->nrc" inputmode="numeric" />
                    </div>
                    <div class="row">
                        <x-field class="col-sm-4" name="economic_activity_code" label="Cód. actividad" :value="$company->economic_activity_code" inputmode="numeric" />
                        <x-field class="col-sm-8" name="economic_activity" label="Actividad económica" :value="$company->economic_activity" />
                    </div>
                </div></section>
            </div>
            <div class="col-lg-6">
                <section class="card h-100"><div class="card-body">
                    <h2 class="h6 mb-3">Contacto y dirección</h2>
                    <div class="row">
                        <x-field class="col-sm-7" name="email" label="Correo" type="email" :value="$company->email" />
                        <x-field class="col-sm-5" name="phone" label="Teléfono" type="tel" :value="$company->phone" />
                    </div>
                    <x-field name="address_line" label="Dirección" :value="$company->address_line" />
                    <div class="row">
                        <x-field class="col-4" name="department_code" label="Departamento" :value="$company->department_code" inputmode="numeric" help="Código" />
                        <x-field class="col-4" name="municipality_code" label="Municipio" :value="$company->municipality_code" inputmode="numeric" help="Código" />
                        <x-field class="col-4" name="district_code" label="Distrito" :value="$company->district_code" inputmode="numeric" help="Código" />
                    </div>
                    <p class="form-text mt-0">Códigos según los catálogos oficiales de Hacienda. La validación contra el catálogo se habilitará con la preparación fiscal.</p>
                </div></section>
            </div>
            <div class="col-12">
                <section class="card"><div class="card-body">
                    <h2 class="h6 mb-3">Preferencias regionales</h2>
                    <div class="row g-3 align-items-end">
                        <div class="col-md-4">
                            <label for="f-timezone" class="form-label">Zona horaria</label>
                            <select id="f-timezone" name="timezone" class="form-select @error('timezone') is-invalid @enderror">
                                @foreach ($timezones as $tz)
                                    <option value="{{ $tz }}" @selected(old('timezone', $company->timezone) === $tz)>{{ $tz }}</option>
                                @endforeach
                            </select>
                            @error('timezone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-3">
                            <label for="f-date_format" class="form-label">Formato de fecha</label>
                            <select id="f-date_format" name="date_format" class="form-select">
                                @foreach (['d/m/Y' => '31/12/2026', 'Y-m-d' => '2026-12-31', 'm/d/Y' => '12/31/2026'] as $fmt => $sample)
                                    <option value="{{ $fmt }}" @selected(old('date_format', $company->date_format) === $fmt)>{{ $sample }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2">
                            <span class="form-label d-block">Moneda</span>
                            <span class="form-control-plaintext">{{ $company->currency }}</span>
                        </div>
                        <div class="col-md-3">
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" role="switch" id="f-pit" name="prices_include_tax" value="1" @checked(old('prices_include_tax', $company->prices_include_tax))>
                                <label class="form-check-label" for="f-pit">Precios con IVA incluido</label>
                            </div>
                        </div>
                    </div>
                </div></section>
            </div>
        </div>
        @if ($canEdit)
            <div class="bs-form-actions"><button type="submit" class="btn btn-primary">Guardar cambios</button></div>
        @endif
    </fieldset>
</form>
@endsection
