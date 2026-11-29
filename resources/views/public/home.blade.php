@extends('layouts.public')

@section('content')
<div class="container my-auto py-5">
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6 text-center">
            <div class="bs-brand-mark fs-3 mb-3">
                <span class="bs-brand-mark__logo" aria-hidden="true"><i class="bi bi-buildings"></i></span>
                <span>BUSINESS SUITE</span>
            </div>
            <p class="lead text-secondary mb-4">Plataforma integral de gestión empresarial.</p>
            <div class="d-flex gap-2 justify-content-center">
                @auth
                    <a href="{{ route('dashboard') }}" class="btn btn-primary">Ir a mi empresa</a>
                @else
                    <a href="{{ route('login') }}" class="btn btn-primary">Iniciar sesión</a>
                    @if (config('business.registration_open'))
                        <a href="{{ route('register') }}" class="btn btn-outline-primary">Registrar empresa</a>
                    @endif
                @endauth
            </div>
        </div>
    </div>
</div>
@endsection
