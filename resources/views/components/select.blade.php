@props(['name', 'label', 'options' => [], 'selected' => null, 'placeholder' => null, 'required' => false])
@php $id = 'f-'.$name; @endphp
<div {{ $attributes->only('class')->merge(['class' => 'mb-3']) }}>
    <label for="{{ $id }}" class="form-label">{{ $label }}@if ($required)<span class="text-danger" aria-hidden="true"> *</span>@endif</label>
    <select id="{{ $id }}" name="{{ $name }}" class="form-select @error($name) is-invalid @enderror" @required($required) {{ $attributes->except('class') }}>
        @if ($placeholder !== null)<option value="">{{ $placeholder }}</option>@endif
        @foreach ($options as $value => $text)<option value="{{ $value }}" @selected((string) old($name, $selected) === (string) $value)>{{ $text }}</option>@endforeach
    </select>
    @error($name)<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>
