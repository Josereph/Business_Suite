@extends('layouts.auth')
@section('title', 'Nueva contraseña')
@section('subtitle', 'Al guardarla se cerrarán tus sesiones abiertas.')

@section('content')
<form method="POST" action="{{ route('password.update') }}" data-once novalidate>
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <x-field name="email" label="Correo electrónico" type="email" :value="$email" autocomplete="username" required />
    <x-field name="password" label="Nueva contraseña" type="password" autocomplete="new-password" required
             help="Mínimo 10 caracteres, con letras y números." />
    <x-field name="password_confirmation" label="Repite la contraseña" type="password" autocomplete="new-password" required />
    <button type="submit" class="btn btn-primary w-100">Guardar contraseña</button>
</form>
@endsection
