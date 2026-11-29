@extends('layouts.auth')
@section('title', 'Iniciar sesión')
@section('subtitle', 'Accede a la gestión de tu empresa.')

@section('content')
<form method="POST" action="{{ route('login.store') }}" data-once novalidate>
    @csrf
    <x-field name="email" label="Correo electrónico" type="email" autocomplete="username" required autofocus />
    <x-field name="password" label="Contraseña" type="password" autocomplete="current-password" required />

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div class="form-check">
            <input class="form-check-input" type="checkbox" name="remember" id="remember" value="1">
            <label class="form-check-label" for="remember">Mantener la sesión</label>
        </div>
        <a href="{{ route('password.request') }}" class="small">¿Olvidaste tu contraseña?</a>
    </div>

    <button type="submit" class="btn btn-primary w-100">Ingresar</button>
</form>

@if (config('business.registration_open'))
    <p class="text-center text-secondary mt-4 mb-0">¿Aún no tienes cuenta? <a href="{{ route('register') }}">Registra tu empresa</a></p>
@endif
@endsection
