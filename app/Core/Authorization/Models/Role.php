<?php

namespace App\Core\Authorization\Models;

use App\Core\Support\HasPublicUlid;
use App\Core\Tenancy\Concerns\BelongsToCompany;
use App\Core\Tenancy\Models\Membership;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Rol configurable por empresa. is_owner concede todos los permisos,
 * incluidos los que se agreguen al catálogo en el futuro.
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property string|null $template_code
 * @property string $name
 * @property string|null $description
 * @property bool $is_owner
 * @property-read Collection<int, Permission> $permissions
 */
class Role extends Model
{
    use BelongsToCompany, HasPublicUlid;

    protected $fillable = ['name', 'description'];

    protected function casts(): array
    {
        return ['is_owner' => 'boolean'];
    }

    /** @return BelongsToMany<Permission, $this> */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions')->withPivot('company_id');
    }

    /** @return BelongsToMany<Membership, $this> */
    public function memberships(): BelongsToMany
    {
        return $this->belongsToMany(Membership::class, 'membership_roles')->withPivot('company_id');
    }
}
