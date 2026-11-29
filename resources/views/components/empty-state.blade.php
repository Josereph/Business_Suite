@props(['icon' => 'inbox', 'title', 'text' => null])
<div class="bs-empty" role="status">
    <div class="bs-empty__icon" aria-hidden="true"><i class="bi bi-{{ $icon }}"></i></div>
    <h2 class="h6 mb-1">{{ $title }}</h2>
    @if ($text)
        <p class="text-secondary mb-3">{{ $text }}</p>
    @endif
    {{ $slot }}
</div>
