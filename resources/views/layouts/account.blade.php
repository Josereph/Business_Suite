<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') · {{ config('app.name') }}</title>
    @vite(['resources/scss/app.scss', 'resources/js/app.js'])
</head>
<body class="bs-plain">
<header class="bs-plain__bar">
    <a href="{{ route('dashboard') }}" class="bs-brand-mark text-decoration-none">
        <span class="bs-brand-mark__logo" aria-hidden="true"><i class="bi bi-buildings"></i></span>
        <span>{{ config('app.name') }}</span>
    </a>
    <form method="POST" action="{{ route('logout') }}" class="ms-auto">
        @csrf
        <button type="submit" class="btn btn-link text-secondary"><i class="bi bi-box-arrow-right me-1" aria-hidden="true"></i>Cerrar sesión</button>
    </form>
</header>
<main id="contenido" class="container py-4 bs-plain__main">
    <x-flash />
    @yield('content')
</main>
</body>
</html>
