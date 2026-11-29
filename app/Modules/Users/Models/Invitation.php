<?php

namespace App\Modules\Users\Models;

use App\Core\Authorization\Models\Role;
use App\Core\Support\HasPublicUlid;
use App\Core\Tenancy\Concerns\BelongsToCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property string $email
 * @property int $role_id
 * @property bool $all_branches
 * @property list<int>|null $branch_ids
 * @property string $token_hash
 * @property int $invited_by_user_id
 * @property Carbon $expires_at
 * @property Carbon|null $accepted_at
 * @property Carbon|null $revoked_at
 * @property Carbon $created_at
 * @property-read Role $role
 * @property-read User $invitedBy
 */
class Invitation extends Model
{
    use BelongsToCompany, HasPublicUlid;

    protected $hidden = ['token_hash'];

    protected $fillable = ['email', 'role_id', 'all_branches', 'branch_ids', 'expires_at'];

    protected function casts(): array
    {
        return [
            'all_branches' => 'boolean',
            'branch_ids' => 'array',
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function isPending(): bool
    {
        return $this->accepted_at === null && $this->revoked_at === null && $this->expires_at->isFuture();
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return BelongsTo<User, $this> */
    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by_user_id');
    }
}
