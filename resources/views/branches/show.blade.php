@extends('layouts.app')
@section('title', $branch->name)

@section('content')
<x-page-header :title="$branch->name" :subtitle="'Código '.$branch->code" :back="route('branches.index')">
    @can('branches.manage')
        <x-slot:actions>
            @if ($branch->isActive())
                <a href="{{ route('branches.edit', $branch) }}" class="btn btn-outline-secondary"><i class="bi bi-pencil" aria-hidden="true"></i> Editar</a>
                <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#archive-branch">Archivar</button>
            @else
                <form method="POST" action="{{ route('branches.restore', $branch) }}" data-once>@csrf
                    <button type="submit" class="btn btn-primary">Reactivar</button></form>
            @endif
        </x-slot:actions>
    @endcan
</x-page-header>

@unless ($branch->isActive())
    <div class="alert alert-secondary">Sucursal archivada: no admite operaciones nuevas. Su historial se conserva.</div>
@endunless

<div class="row g-4">
    <div class="col-lg-4">
        <section class="card"><div class="card-body">
            <h2 class="h6">Datos</h2>
            <dl class="bs-dl mb-0">
                <dt>Dirección</dt><dd>{{ $branch->address_line ?? '—' }}</dd>
                <dt>Departamento / municipio / distrito</dt>
                <dd>{{ $branch->department_code ?? '—' }} / {{ $branch->municipality_code ?? '—' }} / {{ $branch->district_code ?? '—' }}</dd>
                <dt>Teléfono</dt><dd>{{ $branch->phone ?? '—' }}</dd>
                <dt>Responsable</dt><dd>{{ $branch->manager?->user->name ?? '—' }}</dd>
            </dl>
        </div></section>
    </div>
    <div class="col-lg-8">
        <section class="card"><div class="card-body">
            <h2 class="h6">Puntos de venta</h2>
            @if ($branch->pointsOfSale->isEmpty())
                <p class="text-secondary">Esta sucursal no tiene puntos de venta.</p>
            @else
                <div class="table-responsive"><table class="table align-middle">
                    <thead><tr><th scope="col">Código</th><th scope="col">Nombre</th><th scope="col">Estado</th><th scope="col"><span class="visually-hidden">Acciones</span></th></tr></thead>
                    <tbody>
                    @foreach ($branch->pointsOfSale as $pos)
                        <tr>
                            <td class="font-monospace">{{ $pos->code }}</td>
                            <td>{{ $pos->name }}</td>
                            <td>@if ($pos->status === 'active')<span class="badge text-bg-success">Activo</span>@else<span class="badge text-bg-secondary">Archivado</span>@endif</td>
                            <td class="text-end">
                                @can('pos.manage')
                                    @if ($pos->status === 'active')
                                        <form method="POST" action="{{ route('pos.archive', $pos) }}" class="d-inline-flex gap-2" data-once
                                              data-confirm="¿Archivar el punto de venta {{ $pos->name }}? Dejará de estar disponible para operar.">
                                            @csrf
                                            <input type="hidden" name="reason" value="Archivado desde la ficha de la sucursal">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Archivar</button>
                                        </form>
                                    @endif
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
            @endif

            @can('pos.manage')
                @if ($branch->isActive())
                    <form method="POST" action="{{ route('pos.store', $branch) }}" class="row g-2 align-items-end border-top pt-3" data-once novalidate>
                        @csrf
                        <x-field class="col-sm-3 mb-0" name="code" label="Código" maxlength="4" required />
                        <x-field class="col-sm-6 mb-0" name="name" label="Nombre" required />
                        <div class="col-sm-3"><button type="submit" class="btn btn-primary w-100">Agregar</button></div>
                    </form>
                @endif
            @endcan
        </div></section>
    </div>
</div>

@can('branches.manage')
<div class="modal fade" id="archive-branch" tabindex="-1" aria-labelledby="archive-branch-title" aria-hidden="true">
    <div class="modal-dialog"><form method="POST" action="{{ route('branches.archive', $branch) }}" class="modal-content" data-once>
        @csrf
        <div class="modal-header"><h2 class="modal-title h5" id="archive-branch-title">Archivar {{ $branch->name }}</h2>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body">
            <p>La sucursal y sus puntos de venta dejarán de estar disponibles para operar. El historial se conserva y podrás reactivarla.</p>
            <label for="archive-reason" class="form-label">Motivo</label>
            <textarea id="archive-reason" name="reason" class="form-control" rows="2" required maxlength="500"></textarea>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-link" data-bs-dismiss="modal">Cancelar</button>
            <button type="submit" class="btn btn-danger">Archivar</button></div>
    </form></div>
</div>
@endcan
@endsection
