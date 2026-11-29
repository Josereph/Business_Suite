@extends('layouts.auth')
@section('title', 'Invitación a '.$company->trade_name)
@section('subtitle', 'Rol: '.$invitation->role->name.' · Para '.$invitation->email)

@section('content')
@if ($currentUser && mb_strtolower($currentUser->email) !== $invitation->email)
    <div class="alert alert-warning">
        Iniciaste sesión como {{ $currentUser->email }}, pero la invitación es para {{ $invitation->email }}.
        Cierra sesión e ingresa con la cuenta invitada.
    </div>
    <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn btn-outline-secondary w-100">Cerrar sesión</button></form>
@elseif ($currentUser)
    <form method="POST" action="{{ route('invitations.accept', $token) }}" data-once>
        @csrf
        <button type="submit" class="btn btn-primary w-100">Unirme a {{ $company->trade_name }}</button>
    </form>
@elseif ($existingAccount)
    <p>Ya tienes una cuenta con este correo. Inicia sesión y vuelve a abrir este enlace para aceptar.</p>
    <a href="{{ route('login') }}" class="btn btn-primary w-100">Iniciar sesión</a>
@else
    <form method="POST" action="{{ route('invitations.accept', $token) }}" data-once novalidate>
        @csrf
        <x-field name="name" label="Tu nombre" autocomplete="name" required />
        <x-field name="password" label="Contraseña" type="password" autocomplete="new-password" required help="Mínimo 10 caracteres, con letras y números." />
        <x-field name="password_confirmation" label="Repite la contraseña" type="password" autocomplete="new-password" required />
        <button type="submit" class="btn btn-primary w-100">Crear cuenta y unirme</button>
    </form>
@endif
@endsection
