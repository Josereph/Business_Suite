@extends('layouts.auth')
@section('title', 'Registra tu empresa')
@section('subtitle', 'Crea la cuenta del propietario y tu empresa en un solo paso.')

@section('content')
<form method="POST" action="{{ route('register.store') }}" data-once novalidate>
    @csrf
    <x-field name="trade_name" label="Nombre comercial de la empresa" autocomplete="organization" required />
    <x-field name="name" label="Tu nombre" autocomplete="name" required />
    <x-field name="email" label="Correo electrónico" type="email" autocomplete="email" required
             help="Te enviaremos un enlace para confirmarlo." />
    <x-field name="password" label="Contraseña" type="password" autocomplete="new-password" required
             help="Mínimo 10 caracteres, con letras y números." />
    <x-field name="password_confirmation" label="Repite la contraseña" type="password" autocomplete="new-password" required />

    <div class="form-check mb-4">
        <input class="form-check-input @error('terms') is-invalid @enderror" type="checkbox" name="terms" id="terms" value="1" @checked(old('terms')) required>
        <label class="form-check-label" for="terms">Acepto los términos de uso y la política de privacidad.</label>
        @error('terms')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <button type="submit" class="btn btn-primary w-100">Crear cuenta</button>
</form>
<p class="text-center text-secondary mt-4 mb-0">¿Ya tienes cuenta? <a href="{{ route('login') }}">Inicia sesión</a></p>
@endsection
