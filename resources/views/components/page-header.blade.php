@props(['title', 'subtitle' => null, 'back' => null])
<div class="bs-page-header">
    <div class="min-w-0">
        @if ($back)
            <a href="{{ $back }}" class="bs-page-header__back"><i class="bi bi-arrow-left" aria-hidden="true"></i> Volver</a>
        @endif
        <h1 class="bs-page-header__title">{{ $title }}</h1>
        @if ($subtitle)
            <p class="bs-page-header__subtitle">{{ $subtitle }}</p>
        @endif
    </div>
    @if (isset($actions))
        <div class="bs-page-header__actions">{{ $actions }}</div>
    @endif
</div>
