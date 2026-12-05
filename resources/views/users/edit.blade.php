@extends('layouts.app')
@section('title', $member->user->name)

@section('content')
<x-page-header :title="$member->user->name" :subtitle="$member->user->email" :back="route('users.index')">
    @can('users.manage')
        <x-slot:actions>
            @if ($member->isActive())
                @if ($member->user_id !== auth()->id())
                    <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#suspend">Suspender acceso</button>
                @endif
            @else
                <form method="POST" action="{{ route('users.reactivate', $member) }}" data-once>@csrf
                    <button type="submit" class="btn btn-primary">Reactivar acceso</button></form>
            @endif
        </x-slot:actions>
    @endcan
</x-page-header>

@unless ($member->isActive())
    <div class="alert alert-secondary">Acceso suspendido: no puede ingresar a esta empresa.</div>
@endunless

<div class="row g-4">
    <div class="col-lg-7">
        <form method="POST" action="{{ route('users.update', $member) }}" class="card" data-once>
            @csrf @method('PUT')
            <fieldset class="card-body" @disabled(! auth()->user()->can('users.manage'))>
                <h2 class="h6 mb-3">Roles</h2>
                <div class="bs-checklist mb-4">
                    @php $current = array_map('strval', (array) old('roles', $member->roles->pluck('ulid')->all())); @endphp
                    @foreach ($roles as $r)
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="roles[]" value="{{ $r->ulid }}" id="role-{{ $r->ulid }}" @checked(in_array($r->ulid, $current, true))>
                            <label class="form-check-label" for="role-{{ $r->ulid }}">{{ $r->name }} @if ($r->description)<span class="text-secondary small">— {{ $r->description }}</span>@endif</label>
                        </div>
                    @endforeach
                </div>
                @include('users.partials.branch-picker', [
                    'pickerId' => 'edit',
                    'allBranches' => (bool) old('all_branches', $member->all_branches),
                    'selectedBranches' => old('branches', $member->branches->pluck('id')->all()),
                ])
                @can('users.manage')<button type="submit" class="btn btn-primary">Guardar accesos</button>@endcan
            </fieldset>
        </form>
    </div>
    <div class="col-lg-5">
        <section class="card"><div class="card-body">
            <h2 class="h6">Permisos efectivos</h2>
            <p class="small text-secondary">Resultado de la suma de sus roles.</p>
            @if ($effective === [])
                <p class="text-secondary mb-0">Ninguno.</p>
            @else
                <ul class="bs-perm-list">
                    @foreach ($effective as $code)
                        <li><i class="bi bi-check2 text-success" aria-hidden="true"></i> {{ config("permissions.catalog.$code.1", $code) }}</li>
                    @endforeach
                </ul>
            @endif
        </div></section>
    </div>
</div>

@can('users.manage')
<div class="modal fade" id="suspend" tabindex="-1" aria-labelledby="suspend-title" aria-hidden="true">
    <div class="modal-dialog"><form method="POST" action="{{ route('users.suspend', $member) }}" class="modal-content" data-once>
        @csrf
        <div class="modal-header"><h2 class="modal-title h5" id="suspend-title">Suspender a {{ $member->user->name }}</h2>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body">
            <p>Perderá el acceso a esta empresa de inmediato y se cerrarán sus sesiones abiertas. Podrás reactivarlo después.</p>
            <label for="suspend-reason" class="form-label">Motivo</label>
            <textarea id="suspend-reason" name="reason" class="form-control" rows="2" required maxlength="500"></textarea>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-link" data-bs-dismiss="modal">Cancelar</button>
            <button type="submit" class="btn btn-danger">Suspender</button></div>
    </form></div>
</div>
@endcan
@endsection
