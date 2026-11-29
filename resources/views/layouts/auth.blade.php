<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') · {{ config('app.name') }}</title>
    @vite(['resources/scss/app.scss', 'resources/js/app.js'])
</head>
<body class="bs-auth">
    <main class="bs-auth__main">
        <div class="bs-auth__card">
            <a href="{{ route('home') }}" class="bs-brand-mark mb-4 text-decoration-none">
                <span class="bs-brand-mark__logo" aria-hidden="true"><i class="bi bi-buildings"></i></span>
                <span>{{ config('app.name') }}</span>
            </a>
            <h1 class="h4 mb-1">@yield('title')</h1>
            @hasSection('subtitle')
                <p class="text-secondary mb-4">@yield('subtitle')</p>
            @else
                <div class="mb-4"></div>
            @endif

            <x-flash />

            @yield('content')
        </div>
        <p class="bs-auth__foot text-secondary small">&copy; {{ now()->year }} {{ config('app.name') }}</p>
    </main>
</body>
</html>
