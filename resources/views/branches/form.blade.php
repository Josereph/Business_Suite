@extends('layouts.app')
@section('title', $branch->exists ? 'Editar sucursal' : 'Nueva sucursal')

@section('content')
<x-page-header :title="$branch->exists ? 'Editar '.$branch->name : 'Nueva sucursal'"
    :back="$branch->exists ? route('branches.show', $branch) : route('branches.index')" />

<form method="POST" action="{{ $branch->exists ? route('branches.update', $branch) : route('branches.store') }}" data-once novalidate>
    @csrf
    @if ($branch->exists) @method('PUT') @endif
    <section class="card"><div class="card-body">
        <div class="row">
            <x-field class="col-sm-3" name="code" label="Código" :value="$branch->code" required maxlength="4"
                help="Código de establecimiento (4 caracteres)." />
            <x-field class="col-sm-9" name="name" label="Nombre" :value="$branch->name" required />
        </div>
        <x-field name="address_line" label="Dirección" :value="$branch->address_line" />
        <div class="row">
            <x-field class="col-sm-3" name="department_code" label="Departamento" :value="$branch->department_code" inputmode="numeric" />
            <x-field class="col-sm-3" name="municipality_code" label="Municipio" :value="$branch->municipality_code" inputmode="numeric" />
            <x-field class="col-sm-3" name="district_code" label="Distrito" :value="$branch->district_code" inputmode="numeric" />
            <x-field class="col-sm-3" name="phone" label="Teléfono" type="tel" :value="$branch->phone" />
        </div>
        <div class="mb-1">
            <label for="f-manager" class="form-label">Responsable</label>
            <select id="f-manager" name="manager" class="form-select @error('manager') is-invalid @enderror">
                <option value="">Sin responsable</option>
                @foreach ($managers as $m)
                    <option value="{{ $m->ulid }}" @selected(old('manager', $branch->manager?->ulid) === $m->ulid)>{{ $m->user->name }} ({{ $m->user->email }})</option>
                @endforeach
            </select>
            @error('manager')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    </div></section>
    <div class="bs-form-actions">
        <a href="{{ $branch->exists ? route('branches.show', $branch) : route('branches.index') }}" class="btn btn-link">Cancelar</a>
        <button type="submit" class="btn btn-primary">{{ $branch->exists ? 'Guardar cambios' : 'Crear sucursal' }}</button>
    </div>
</form>
@endsection
