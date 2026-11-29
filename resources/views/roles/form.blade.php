@extends('layouts.app')
@section('title', $role->exists ? $role->name : 'Nuevo rol')

@php
    $moduleNames = ['company' => 'Empresa', 'branches' => 'Sucursales y puntos de venta', 'users' => 'Usuarios y roles', 'audit' => 'Auditoría', 'subscription' => 'Suscripción'];
    $editable = auth()->user()->can('roles.manage') && ! $role->is_owner;
    $checked = old('permissions', $selected);
@endphp

@section('content')
<x-page-header :title="$role->exists ? $role->name : 'Nuevo rol'" :back="route('roles.index')">
    @if ($role->exists && $editable)
        <x-slot:actions>
            <form method="POST" action="{{ route('roles.destroy', $role) }}" data-confirm="¿Eliminar el rol {{ $role->name }}? Solo es posible si nadie lo tiene asignado.">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-outline-danger">Eliminar rol</button>
            </form>
        </x-slot:actions>
    @endif
</x-page-header>

@if ($role->is_owner)
    <div class="alert alert-info">El rol propietario tiene todos los permisos, incluidos los de módulos futuros. Solo un propietario puede asignarlo, y siempre debe quedar al menos uno.</div>
@endif

<form method="POST" action="{{ $role->exists ? route('roles.update', $role) : route('roles.store') }}" data-once novalidate>
    @csrf
    @if ($role->exists) @method('PUT') @endif
    <fieldset @disabled(! $editable)>
        <section class="card mb-4"><div class="card-body">
            <div class="row">
                <x-field class="col-md-5" name="name" label="Nombre" :value="$role->name" required />
                <x-field class="col-md-7" name="description" label="Descripción" :value="$role->description" />
            </div>
        </div></section>

        @unless ($role->is_owner)
            <div class="row g-3">
                @foreach ($groups as $module => $permissions)
                    <div class="col-md-6 col-xl-4">
                        <section class="card h-100"><div class="card-body">
                            <h2 class="h6">{{ $moduleNames[$module] ?? ucfirst($module) }}</h2>
                            @foreach ($permissions as $code => $label)
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $code }}" id="p-{{ $code }}" @checked(in_array($code, $checked, true))>
                                    <label class="form-check-label" for="p-{{ $code }}">{{ $label }}</label>
                                </div>
                            @endforeach
                        </div></section>
                    </div>
                @endforeach
            </div>
            <p class="small text-secondary mt-3">Solo puedes conceder o retirar permisos que tú mismo tienes.</p>
        @endunless

        @if ($editable)
            <div class="bs-form-actions"><button type="submit" class="btn btn-primary">{{ $role->exists ? 'Guardar cambios' : 'Crear rol' }}</button></div>
        @endif
    </fieldset>
</form>
@endsection
