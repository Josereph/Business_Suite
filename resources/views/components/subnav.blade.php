@props(['items'])
<ul class="nav nav-underline mb-3 d-print-none">
    @foreach ($items as [$route, $label, $match])
        <li class="nav-item"><a @class(['nav-link', 'active' => request()->routeIs($match)]) href="{{ route($route) }}">{{ $label }}</a></li>
    @endforeach
</ul>
