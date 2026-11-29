@extends('layouts.account')
@section('title', 'Elige una empresa')

@section('content')
<div class="row justify-content-center">
    <div class="col-md-8 col-lg-6">
        <x-page-header title="Elige una empresa" subtitle="Tu cuenta tiene acceso a estas empresas." />

        @forelse ($companies as $company)
            <form method="POST" action="{{ route('companies.switch') }}" class="mb-2">
                @csrf
                <input type="hidden" name="company" value="{{ $company->ulid }}">
                <button type="submit" class="bs-choice">
                    <span class="bs-choice__icon" aria-hidden="true"><i class="bi bi-building"></i></span>
                    <span class="bs-choice__body">
                        <span class="bs-choice__title">{{ $company->trade_name }}</span>
                        @if ($company->legal_name)<span class="bs-choice__meta">{{ $company->legal_name }}</span>@endif
                    </span>
                    <i class="bi bi-chevron-right text-secondary" aria-hidden="true"></i>
                </button>
            </form>
        @empty
            <x-empty-state icon="building-slash" title="No tienes acceso a ninguna empresa"
                text="Tu acceso pudo haber sido suspendido. Pide a un administrador que te invite de nuevo." />
        @endforelse
    </div>
</div>
@endsection
