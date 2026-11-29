@extends('layouts.auth')
@section('title', 'Recuperar contraseña')
@section('subtitle', 'Escribe tu correo y te enviaremos un enlace para crear una nueva.')

@section('content')
<form method="POST" action="{{ route('password.email') }}" data-once novalidate>
    @csrf
    <x-field name="email" label="Correo electrónico" type="email" autocomplete="username" required autofocus />
    <button type="submit" class="btn btn-primary w-100">Enviar enlace</button>
</form>
<p class="text-center mt-4 mb-0"><a href="{{ route('login') }}"><i class="bi bi-arrow-left" aria-hidden="true"></i> Volver a iniciar sesión</a></p>
@endsection
