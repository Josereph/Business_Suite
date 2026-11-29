@extends('layouts.app')
@section('title', 'Inicio')

@section('content')
<x-page-header :title="$company->trade_name" subtitle="Estado de la empresa y de su plan." />

@unless ($operative)
    <div class="alert alert-warning d-flex gap-2" role="alert">
        <i class="bi bi-exclamation-triangle-fill mt-1" aria-hidden="true"></i>
        <div>La suscripción no está activa. Puedes consultar la información, pero no registrar cambios hasta regularizarla.</div>
    </div>
@endunless

<div class="row g-3 mb-4">
    @foreach ($usage as $u)
        <div class="col-sm-6 col-xl-3">
            <div class="bs-stat">
                <div class="bs-stat__label"><i class="bi bi-{{ $u['icon'] }}" aria-hidden="true"></i> {{ $u['label'] }}</div>
                <div class="bs-stat__value">{{ number_format($u['used']) }}<span class="bs-stat__limit"> / {{ $u['limit'] === null ? 'sin límite' : number_format($u['limit']) }}</span></div>
                @if ($u['limit'])
                    @php $pct = min(100, (int) round($u['used'] * 100 / $u['limit'])); @endphp
                    <div class="progress bs-stat__bar" role="progressbar" aria-label="Uso de {{ $u['label'] }}" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100">
                        <div class="progress-bar bs-w-{{ intdiv($pct, 5) * 5 }} @if ($pct >= 100) bg-danger @elseif ($pct >= 80) bg-warning @endif"></div>
                    </div>
                @endif
            </div>
        </div>
    @endforeach
    <div class="col-sm-6 col-xl-3">
        <div class="bs-stat">
            <div class="bs-stat__label"><i class="bi bi-patch-check" aria-hidden="true"></i> Plan</div>
            @if ($subscription)
                <div class="bs-stat__value bs-stat__value--text">{{ $subscription->plan->name }}</div>
                <div class="small text-secondary">
                    @switch($subscription->status)
                        @case('trialing') Prueba hasta el {{ $subscription->trial_ends_at?->setTimezone($company->timezone)->format('d/m/Y') }} @break
                        @case('active') Activa hasta el {{ $subscription->current_period_end?->setTimezone($company->timezone)->format('d/m/Y') }} @break
                        @case('past_due') Pago pendiente @break
                        @case('suspended') Suspendida @break
                        @default Cancelada
                    @endswitch
                </div>
            @else
                <div class="bs-stat__value bs-stat__value--text">Sin suscripción</div>
            @endif
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <section class="card h-100">
            <div class="card-body">
                <h2 class="h6">Primeros pasos</h2>
                <ol class="bs-steps">
                    <li class="@if ($missingFiscal === []) is-done @endif">
                        <strong>Completa los datos de la empresa.</strong>
                        @if ($missingFiscal !== [])
                            <span class="text-secondary">Falta: {{ implode(', ', $missingFiscal) }}.</span>
                            @can('company.update')<a href="{{ route('company.edit') }}">Completar</a>@endcan
                        @endif
                    </li>
                    <li class="@if ($usage[1]['used'] > 0) is-done @endif">
                        <strong>Revisa tus sucursales y puntos de venta.</strong>
                        @can('branches.view')<a href="{{ route('branches.index') }}">Ver sucursales</a>@endcan
                    </li>
                    <li class="@if ($usage[0]['used'] > 1) is-done @endif">
                        <strong>Invita a tu equipo</strong> y asígnales un rol.
                        @can('users.invite')<a href="{{ route('users.index') }}">Invitar</a>@endcan
                    </li>
                </ol>
                <p class="small text-secondary mb-0">Catálogo, inventario, ventas y reportes se habilitarán en esta pantalla a medida que estén disponibles.</p>
            </div>
        </section>
    </div>
    <div class="col-lg-5">
        <section class="card h-100">
            <div class="card-body">
                <h2 class="h6">Datos fiscales</h2>
                <dl class="bs-dl mb-0">
                    <dt>Razón social</dt><dd>{{ $company->legal_name ?? '—' }}</dd>
                    <dt>NIT</dt><dd>{{ $company->nit ?? '—' }}</dd>
                    <dt>NRC</dt><dd>{{ $company->nrc ?? '—' }}</dd>
                    <dt>Moneda</dt><dd>{{ $company->currency }}</dd>
                    <dt>Zona horaria</dt><dd>{{ $company->timezone }}</dd>
                </dl>
                <p class="small text-secondary mt-3 mb-0"><i class="bi bi-info-circle" aria-hidden="true"></i>
                    La facturación electrónica (DTE) no está habilitada. Los comprobantes que emita el sistema son internos y no sustituyen documentos fiscales.</p>
            </div>
        </section>
    </div>
</div>
@endsection
