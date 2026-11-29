@props([
    'name',
    'label',
    'type' => 'text',
    'value' => null,
    'help' => null,
    'required' => false,
    'autocomplete' => null,
])
@php
    $id = 'f-'.str_replace(['[', ']', '.'], '-', $name);
    $dotName = str_replace(['[', ']'], ['.', ''], $name);
    $hasError = $errors->has($dotName);
@endphp
<div {{ $attributes->only('class')->merge(['class' => 'mb-3']) }}>
    <label for="{{ $id }}" class="form-label">
        {{ $label }}@if ($required)<span class="text-danger" aria-hidden="true"> *</span>@endif
    </label>
    <input
        type="{{ $type }}"
        id="{{ $id }}"
        name="{{ $name }}"
        @if ($type !== 'password') value="{{ old($dotName, $value) }}" @endif
        class="form-control @if ($hasError) is-invalid @endif"
        @if ($required) required aria-required="true" @endif
        @if ($autocomplete) autocomplete="{{ $autocomplete }}" @endif
        @if ($help || $hasError) aria-describedby="{{ $id }}-desc" @endif
        @if ($hasError) aria-invalid="true" @endif
        {{ $attributes->except('class') }}
    >
    @if ($hasError)
        <div id="{{ $id }}-desc" class="invalid-feedback">{{ $errors->first($dotName) }}</div>
    @elseif ($help)
        <div id="{{ $id }}-desc" class="form-text">{{ $help }}</div>
    @endif
</div>
