@extends('layouts.auth')
@section('title', 'Nueva contraseña')
@section('subtitle', 'Al guardarla se cerrarán tus sesiones abiertas.')

@section('content')
@error('token')
    <div class="alert alert-danger" role="alert">{{ $message }} <a href="{{ route('password.request') }}" class="alert-link">Solicitar un enlace nuevo</a></div>
@enderror
<form method="POST" action="{{ route('password.update') }}" data-once novalidate>
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    {{-- El correo viene del enlace y no se puede cambiar: no tiene "name", así que no se envía. --}}
    <div class="mb-3">
        <label for="f-email" class="form-label">Correo electrónico</label>
        <input type="email" id="f-email" class="form-control-plaintext fw-semibold" value="{{ $email }}" autocomplete="username" readonly aria-readonly="true">
    </div>
    <x-field name="password" label="Nueva contraseña" type="password" autocomplete="new-password" required
             help="Mínimo 10 caracteres, con letras y números." />
    <x-field name="password_confirmation" label="Repite la contraseña" type="password" autocomplete="new-password" required />
    <button type="submit" class="btn btn-primary w-100">Guardar contraseña</button>
</form>
@endsection
