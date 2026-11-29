@extends('layouts.app')
@section('title', 'Usuarios')

@section('content')
<x-page-header title="Usuarios" subtitle="Personas con acceso a la empresa, sus roles y sucursales.">
    @can('users.invite')
        <x-slot:actions>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#invite"><i class="bi bi-person-plus" aria-hidden="true"></i> Invitar</button>
        </x-slot:actions>
    @endcan
</x-page-header>

<form method="GET" class="bs-filters" role="search">
    <label for="q" class="visually-hidden">Buscar</label>
    <input id="q" type="search" name="q" value="{{ $search }}" class="form-control" placeholder="Buscar por nombre o correo">
    <label for="status-filter" class="visually-hidden">Estado</label>
    <select id="status-filter" name="status" class="form-select" data-autosubmit>
        <option value="">Todos los estados</option>
        <option value="active" @selected($status === 'active')>Activos</option>
        <option value="suspended" @selected($status === 'suspended')>Suspendidos</option>
    </select>
    <button type="submit" class="btn btn-outline-secondary">Filtrar</button>
</form>

@if ($members->isEmpty())
    <x-empty-state icon="people" title="Sin resultados" text="Ningún usuario coincide con el filtro." />
@else
    <div class="card"><div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th scope="col">Usuario</th><th scope="col">Roles</th><th scope="col">Sucursales</th><th scope="col">Estado</th><th scope="col"><span class="visually-hidden">Acciones</span></th></tr></thead>
            <tbody>
            @foreach ($members as $m)
                <tr>
                    <td><div class="fw-semibold">{{ $m->user->name }}</div><div class="small text-secondary">{{ $m->user->email }}</div></td>
                    <td>@foreach ($m->roles as $r)<span class="badge @if ($r->is_owner) text-bg-primary @else bs-badge-soft @endif me-1">{{ $r->name }}</span>@endforeach</td>
                    <td class="small">{{ $m->all_branches ? 'Todas' : $m->branches->pluck('name')->join(', ') }}</td>
                    <td>@if ($m->isActive())<span class="badge text-bg-success">Activo</span>@else<span class="badge text-bg-secondary">Suspendido</span>@endif</td>
                    <td class="text-end"><a href="{{ route('users.edit', $m) }}" class="btn btn-sm btn-outline-secondary">Ver</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div></div>
    <div class="mt-3">{{ $members->links() }}</div>
@endif

@if ($invitations->isNotEmpty())
    <h2 class="h6 mt-4">Invitaciones pendientes</h2>
    <div class="card"><ul class="list-group list-group-flush">
        @foreach ($invitations as $inv)
            <li class="list-group-item d-flex align-items-center gap-3">
                <i class="bi bi-envelope text-secondary" aria-hidden="true"></i>
                <div class="flex-grow-1">
                    <div>{{ $inv->email }} <span class="badge bs-badge-soft">{{ $inv->role->name }}</span></div>
                    <div class="small text-secondary">Invitó {{ $inv->invitedBy->name }} · vence {{ $inv->expires_at->diffForHumans() }}</div>
                </div>
                @can('users.invite')
                    <form method="POST" action="{{ route('invitations.destroy', $inv) }}" data-confirm="¿Revocar la invitación a {{ $inv->email }}?">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-outline-danger">Revocar</button>
                    </form>
                @endcan
            </li>
        @endforeach
    </ul></div>
@endif

@can('users.invite')
<div class="modal fade" id="invite" tabindex="-1" aria-labelledby="invite-title" aria-hidden="true">
    <div class="modal-dialog"><form method="POST" action="{{ route('invitations.store') }}" class="modal-content" data-once novalidate>
        @csrf
        <div class="modal-header"><h2 class="modal-title h5" id="invite-title">Invitar usuario</h2>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body">
            <x-field name="email" label="Correo" type="email" required />
            <div class="mb-3">
                <label for="inv-role" class="form-label">Rol</label>
                <select id="inv-role" name="role" class="form-select" required>
                    @foreach ($roles as $r)<option value="{{ $r->id }}" @selected((int) old('role') === $r->id)>{{ $r->name }}</option>@endforeach
                </select>
            </div>
            @include('users.partials.branch-picker', ['allBranches' => (bool) old('all_branches', true), 'selectedBranches' => old('branches', [])])
            <p class="small text-secondary mb-0">Plazas en uso: {{ $seats }} (usuarios activos e invitaciones pendientes). La invitación vence en 7 días.</p>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-link" data-bs-dismiss="modal">Cancelar</button>
            <button type="submit" class="btn btn-primary">Enviar invitación</button></div>
    </form></div>
</div>
@endcan
@endsection
