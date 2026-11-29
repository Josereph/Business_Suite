@extends('layouts.app')
@section('title', 'Sucursales')

@section('content')
<x-page-header title="Sucursales" subtitle="Cada sucursal tiene su propio inventario, cajas y numeración.">
    @can('branches.manage')
        <x-slot:actions>
            <a href="{{ route('branches.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg" aria-hidden="true"></i> Nueva sucursal</a>
        </x-slot:actions>
    @endcan
</x-page-header>

<ul class="nav nav-underline mb-3">
    <li class="nav-item"><a class="nav-link @if ($status === 'active') active @endif" href="{{ route('branches.index') }}">Activas</a></li>
    <li class="nav-item"><a class="nav-link @if ($status === 'archived') active @endif" href="{{ route('branches.index', ['status' => 'archived']) }}">Archivadas</a></li>
</ul>

@if ($branches->isEmpty())
    <x-empty-state icon="shop" :title="$status === 'active' ? 'No hay sucursales activas' : 'No hay sucursales archivadas'" />
@else
    <div class="card"><div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr>
                <th scope="col">Código</th><th scope="col">Nombre</th><th scope="col">Responsable</th>
                <th scope="col" class="text-end">Puntos de venta</th><th scope="col"><span class="visually-hidden">Acciones</span></th>
            </tr></thead>
            <tbody>
            @foreach ($branches as $branch)
                <tr>
                    <td><span class="font-monospace">{{ $branch->code }}</span></td>
                    <td><a href="{{ route('branches.show', $branch) }}" class="fw-semibold">{{ $branch->name }}</a>
                        @if ($branch->address_line)<div class="small text-secondary">{{ $branch->address_line }}</div>@endif</td>
                    <td>{{ $branch->manager?->user->name ?? '—' }}</td>
                    <td class="text-end">{{ $branch->points_of_sale_count }}</td>
                    <td class="text-end"><a href="{{ route('branches.show', $branch) }}" class="btn btn-sm btn-outline-secondary">Ver</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div></div>
    <div class="mt-3">{{ $branches->links() }}</div>
@endif
@endsection
