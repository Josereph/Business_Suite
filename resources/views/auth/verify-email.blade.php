@extends('layouts.auth')
@section('title', 'Confirma tu correo')
@section('subtitle', 'Te enviamos un enlace a '.auth()->user()->email.'. Ábrelo para activar tu cuenta.')

@section('content')
<div class="d-grid gap-2">
    <form method="POST" action="{{ route('verification.send') }}" data-once>
        @csrf
        <button type="submit" class="btn btn-primary w-100">Reenviar enlace</button>
    </form>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="btn btn-link w-100 text-secondary">Cerrar sesión</button>
    </form>
</div>
<p class="small text-secondary mt-3 mb-0">¿No lo encuentras? Revisa la carpeta de correo no deseado.</p>
@endsection
