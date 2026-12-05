@extends('layouts.account')
@section('title', 'Seguridad y sesiones')

@php
    $eventLabels = [
        'login' => 'Inicio de sesión', 'login_failed' => 'Intento fallido', 'lockout' => 'Bloqueo por intentos',
        'logout' => 'Cierre de sesión', 'password_reset_requested' => 'Solicitud de recuperación',
        'password_reset' => 'Contraseña restablecida', 'password_changed' => 'Contraseña cambiada',
        'email_verified' => 'Correo confirmado', 'session_revoked' => 'Sesión cerrada a distancia',
        'registered' => 'Registro', 'company_switched' => 'Cambio de empresa',
        'registration_duplicate' => 'Intento de registro con tu correo',
    ];
@endphp

@section('content')
<x-page-header title="Seguridad y sesiones" :subtitle="$user->email" :back="route('dashboard')" />

<div class="row g-4">
    <div class="col-lg-5">
        <section class="card">
            <div class="card-body">
                <h2 class="h6 mb-3">Cambiar contraseña</h2>
                <form method="POST" action="{{ route('account.password') }}" data-once novalidate>
                    @csrf @method('PUT')
                    <x-field name="current_password" label="Contraseña actual" type="password" autocomplete="current-password" required />
                    <x-field name="password" label="Nueva contraseña" type="password" autocomplete="new-password" required help="Mínimo 10 caracteres, con letras y números." />
                    <x-field name="password_confirmation" label="Repite la nueva contraseña" type="password" autocomplete="new-password" required />
                    <button type="submit" class="btn btn-primary">Actualizar contraseña</button>
                </form>
            </div>
        </section>
    </div>

    <div class="col-lg-7">
        <section class="card mb-4">
            <div class="card-body">
                <h2 class="h6 mb-3">Sesiones abiertas</h2>
                <ul class="list-group list-group-flush">
                    @foreach ($sessions as $s)
                        <li class="list-group-item px-0 d-flex align-items-center gap-3">
                            <i class="bi bi-{{ str_contains((string) $s->agent, 'Mobile') ? 'phone' : 'laptop' }} fs-4 text-secondary" aria-hidden="true"></i>
                            <div class="flex-grow-1 min-w-0">
                                <div class="text-truncate" title="{{ $s->agent }}">{{ \Illuminate\Support\Str::limit((string) $s->agent, 70) ?: 'Dispositivo desconocido' }}</div>
                                <div class="small text-secondary">{{ $s->ip }} · activa {{ $s->last_activity->diffForHumans() }}</div>
                            </div>
                            @if ($s->current)
                                <span class="badge text-bg-success">Esta sesión</span>
                            @else
                                <form method="POST" action="{{ route('account.sessions.destroy', $s->key) }}">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Cerrar</button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if ($sessions->count() > 1)
                    <form method="POST" action="{{ route('account.sessions.others') }}" class="row g-2 align-items-end mt-2" data-once>
                        @csrf
                        <div class="col-sm">
                            <label for="others-pass" class="form-label small">Confirma tu contraseña para cerrar todas las demás</label>
                            <input id="others-pass" type="password" name="current_password" class="form-control @error('current_password') is-invalid @enderror" autocomplete="current-password" required>
                        </div>
                        <div class="col-sm-auto">
                            <button type="submit" class="btn btn-outline-danger">Cerrar las demás</button>
                        </div>
                    </form>
                @endif
            </div>
        </section>

        <section class="card">
            <div class="card-body">
                <h2 class="h6 mb-3">Actividad reciente de tu cuenta</h2>
                @if ($events->isEmpty())
                    <p class="text-secondary mb-0">Sin actividad registrada.</p>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead><tr><th scope="col">Evento</th><th scope="col">IP</th><th scope="col">Fecha (UTC)</th></tr></thead>
                            <tbody>
                            @foreach ($events as $e)
                                <tr>
                                    <td>{{ $eventLabels[$e->event] ?? $e->event }}</td>
                                    <td>{{ $e->ip_address }}</td>
                                    <td class="text-nowrap">{{ \Illuminate\Support\Carbon::parse($e->created_at)->format('d/m/Y H:i') }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </section>
    </div>
</div>
@endsection
