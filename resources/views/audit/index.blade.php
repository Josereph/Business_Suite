@extends('layouts.app')
@section('title', 'Auditoría')

@section('content')
<x-page-header title="Auditoría" subtitle="Registro inalterable de las operaciones relevantes. Horas en la zona de la empresa." />

<form method="GET" class="bs-filters">
    <label for="f-action" class="visually-hidden">Acción</label>
    <select id="f-action" name="action" class="form-select">
        <option value="">Todas las acciones</option>
        @foreach ($actions as $a)<option value="{{ $a }}" @selected(($filters['action'] ?? null) === $a)>{{ $a }}</option>@endforeach
    </select>
    <label for="f-from" class="visually-hidden">Desde</label>
    <input id="f-from" type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="form-control @error('from') is-invalid @enderror" aria-label="Desde">
    <label for="f-to" class="visually-hidden">Hasta</label>
    <input id="f-to" type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="form-control @error('to') is-invalid @enderror" aria-label="Hasta">
    <button type="submit" class="btn btn-outline-secondary">Filtrar</button>
</form>

@if ($logs->isEmpty())
    <x-empty-state icon="journal" title="Sin registros" text="No hay operaciones que coincidan con el filtro." />
@else
    <div class="card"><div class="table-responsive">
        <table class="table align-middle mb-0 bs-audit">
            <thead><tr><th scope="col">Fecha</th><th scope="col">Usuario</th><th scope="col">Acción</th><th scope="col">Detalle</th></tr></thead>
            <tbody>
            @foreach ($logs as $log)
                <tr>
                    <td class="text-nowrap">{{ $log->created_at->setTimezone($tz)->format('d/m/Y H:i:s') }}</td>
                    <td>{{ $log->user?->name ?? 'Sistema' }}<div class="small text-secondary">{{ $log->ip_address }}</div></td>
                    <td><code>{{ $log->action }}</code>@if ($log->subject_type)<div class="small text-secondary">{{ $log->subject_type }} #{{ $log->subject_id }}</div>@endif</td>
                    <td class="small">
                        @if ($log->reason)<div><strong>Motivo:</strong> {{ $log->reason }}</div>@endif
                        @if ($log->before !== null || $log->after !== null)
                            <details><summary>Cambios</summary>
                                <pre class="bs-json mb-0">@if ($log->before !== null)Antes: {{ json_encode($log->before, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}
@endif @if ($log->after !== null)Después: {{ json_encode($log->after, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}@endif</pre>
                            </details>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div></div>
    <div class="mt-3">{{ $logs->links() }}</div>
@endif
@endsection
