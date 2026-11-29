@if (session('status'))
    <div class="alert alert-success d-flex gap-2 align-items-start" role="status">
        <i class="bi bi-check-circle-fill mt-1" aria-hidden="true"></i>
        <div>{{ session('status') }}</div>
    </div>
@endif
@if (session('error'))
    <div class="alert alert-danger d-flex gap-2 align-items-start" role="alert">
        <i class="bi bi-exclamation-octagon-fill mt-1" aria-hidden="true"></i>
        <div>{{ session('error') }}</div>
    </div>
@endif
@if ($errors->any() && ! ($errorsInline ?? false))
    <div class="alert alert-danger" role="alert">
        <div class="d-flex gap-2 align-items-start">
            <i class="bi bi-exclamation-triangle-fill mt-1" aria-hidden="true"></i>
            <div>
                <strong>Revisa los datos marcados.</strong>
                @if ($errors->count() === 1)
                    <div>{{ $errors->first() }}</div>
                @endif
            </div>
        </div>
    </div>
@endif
