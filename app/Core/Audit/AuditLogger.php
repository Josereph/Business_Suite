<?php

namespace App\Core\Audit;

use App\Core\Audit\Models\AuditLog;
use App\Core\Tenancy\CompanyContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;

/**
 * Registra operaciones relevantes en la bitácora de la empresa del contexto.
 * Se llama dentro de la transacción del servicio de negocio: si la operación
 * se revierte, su registro de auditoría también.
 */
class AuditLogger
{
    /** Atributos que nunca se guardan en la bitácora. */
    private const REDACTED = ['password', 'remember_token', 'token_hash', 'token', 'secret'];

    public function __construct(
        private readonly CompanyContext $context,
        private readonly Request $request,
    ) {}

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(string $action, ?Model $subject = null, ?array $before = null, ?array $after = null, ?string $reason = null): AuditLog
    {
        $log = new AuditLog;
        $log->forceFill([
            'user_id' => Auth::id(),
            'branch_id' => $this->context->currentBranchId(),
            'action' => $action,
            'subject_type' => $subject !== null ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'before' => $before !== null ? $this->clean($before) : null,
            'after' => $after !== null ? $this->clean($after) : null,
            'reason' => $reason,
            'ip_address' => $this->request->ip(),
            'user_agent' => mb_substr((string) $this->request->userAgent(), 0, 255),
        ]);
        $log->save();

        return $log;
    }

    /**
     * Registra un cambio de modelo con solo los atributos modificados.
     *
     * @param  array<string, mixed>  $original  atributos antes de guardar
     */
    public function recordChanges(string $action, Model $subject, array $original, ?string $reason = null): ?AuditLog
    {
        $changes = Arr::except($subject->getChanges(), ['updated_at']);

        if ($changes === []) {
            return null;
        }

        return $this->record($action, $subject, Arr::only($original, array_keys($changes)), $changes, $reason);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function clean(array $data): array
    {
        foreach (self::REDACTED as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = '[omitido]';
            }
        }

        return $data;
    }
}
