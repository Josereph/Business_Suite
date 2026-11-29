@extends('layouts.app')
@section('title', 'Roles y permisos')

@section('content')
<x-page-header title="Roles y permisos" subtitle="Los roles agrupan permisos. Un usuario puede tener varios roles.">
    @can('roles.manage')
        <x-slot:actions><a href="{{ route('roles.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg" aria-hidden="true"></i> Nuevo rol</a></x-slot:actions>
    @endcan
</x-page-header>

<div class="card"><div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
        <thead><tr><th scope="col">Rol</th><th scope="col" class="text-end">Permisos</th><th scope="col" class="text-end">Usuarios</th><th scope="col"><span class="visually-hidden">Acciones</span></th></tr></thead>
        <tbody>
        @foreach ($roles as $role)
            <tr>
                <td><div class="fw-semibold">{{ $role->name }} @if ($role->is_owner)<span class="badge text-bg-primary">Acceso total</span>@endif</div>
                    @if ($role->description)<div class="small text-secondary">{{ $role->description }}</div>@endif</td>
                <td class="text-end">{{ $role->is_owner ? 'Todos' : $role->permissions_count }}</td>
                <td class="text-end">{{ $role->memberships_count }}</td>
                <td class="text-end"><a href="{{ route('roles.edit', $role) }}" class="btn btn-sm btn-outline-secondary">Ver</a></td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div></div>
@endsection
