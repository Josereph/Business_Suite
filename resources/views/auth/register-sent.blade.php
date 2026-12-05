@extends('layouts.auth')
@section('title', 'Revisa tu correo')
@section('subtitle', 'Enviamos las instrucciones para continuar a '.$email.'.')

@section('content')
<p>Abre el enlace del correo para confirmar tu dirección y luego inicia sesión con la contraseña que elegiste.</p>
<p class="small text-secondary">¿No lo encuentras? Revisa la carpeta de correo no deseado. El enlace vence en {{ config('auth.verification.expire', 60) }} minutos; si vence, inicia sesión y pide uno nuevo.</p>
<a href="{{ route('login') }}" class="btn btn-primary w-100">Ir a iniciar sesión</a>
@endsection
