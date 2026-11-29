<?php

namespace App\Core\Audit\Models;

use App\Core\Tenancy\Concerns\BelongsToCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Bitácora de auditoría de la empresa. Solo inserción: la aplicación no la
 * modifica ni la borra, y el usuario de base de datos tampoco puede (ADR 0004).
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $user_id
 * @property int|null $branch_id
 * @property string $action
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property array<string, mixed>|null $before
 * @property array<string, mixed>|null $after
 * @property string|null $reason
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property Carbon $created_at
 * @property-read User|null $user
 */
class AuditLog extends Model
{
    use BelongsToCompany;

    protected $table = 'audit_log';

    public const UPDATED_AT = null;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array', 'created_at' => 'datetime'];
    }

    public static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('La auditoría no se modifica.'));
        static::deleting(fn () => throw new \LogicException('La auditoría no se borra.'));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
