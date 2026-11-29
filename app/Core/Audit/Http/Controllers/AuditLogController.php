<?php

namespace App\Core\Audit\Http\Controllers;

use App\Core\Audit\Models\AuditLog;
use App\Core\Tenancy\CompanyContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Consulta de la bitácora. Solo lectura. Las fechas del filtro se
 * interpretan en la zona horaria de la empresa y se convierten a UTC.
 */
class AuditLogController extends Controller
{
    public function __invoke(Request $request, CompanyContext $context): View
    {
        $filters = $request->validate([
            'action' => ['nullable', 'string', 'max:80', 'regex:/^[a-z_.]+$/'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $tz = $context->company()->timezone;
        $allowed = $context->allowedBranchIds();

        $logs = AuditLog::query()
            ->with('user')
            ->when($filters['action'] ?? null, fn ($q, $action) => $q->where('action', 'like', addcslashes((string) $action, '%_\\').'%'))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('created_at', '>=', Carbon::parse((string) $from, $tz)->startOfDay()->utc()))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('created_at', '<=', Carbon::parse((string) $to, $tz)->endOfDay()->utc()))
            // Usuarios limitados a ciertas sucursales no ven la actividad de las demás.
            ->when($allowed !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('branch_id')->orWhereIn('branch_id', $allowed)))
            ->orderByDesc('id')
            ->paginate(50)->withQueryString();

        $actions = AuditLog::query()->distinct()->orderBy('action')->pluck('action');

        return view('audit.index', compact('logs', 'actions', 'filters', 'tz'));
    }
}
