<?php

namespace App\Core\Tenancy\Models;

use App\Core\Authorization\Models\Role;
use App\Core\Support\HasPublicUlid;
use App\Core\Tenancy\Concerns\BelongsToCompany;
use App\Models\User;
use App\Modules\Branches\Models\Branch;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Vínculo usuario–empresa (D3).
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property int $user_id
 * @property string $status
 * @property bool $all_branches
 * @property-read User $user
 * @property-read Collection<int, Role> $roles
 * @property-read Collection<int, Branch> $branches
 */
class Membership extends Model
{
    use BelongsToCompany, HasPublicUlid;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = ['user_id', 'status', 'all_branches'];

    protected function casts(): array
    {
        return ['all_branches' => 'boolean'];
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsToMany<Role, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'membership_roles')
            ->withPivot('company_id');
    }

    /** @return BelongsToMany<Branch, $this> */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'membership_branches')
            ->withPivot('company_id');
    }

    public function isOwner(): bool
    {
        return $this->roles->contains(fn (Role $role) => $role->is_owner);
    }
}
