<?php

namespace App\Core\Authorization;

use App\Core\Tenancy\CompanyContext;
use App\Core\Tenancy\Models\Membership;
use Illuminate\Support\Facades\DB;

/**
 * Resuelve los permisos efectivos de una membresía (unión de sus roles).
 * Un rol propietario concede todo el catálogo.
 */
class PermissionResolver
{
    /** @var array<int, array{owner: bool, codes: array<string, true>}> */
    private array $cache = [];

    public function __construct(private readonly CompanyContext $context) {}

    public static function isCatalogPermission(string $ability): bool
    {
        return array_key_exists($ability, (array) config('permissions.catalog'));
    }

    /** Permiso del usuario del contexto actual. */
    public function allows(string $permission): bool
    {
        $membership = $this->context->membership();

        return $membership !== null && $membership->isActive() && $this->membershipAllows($membership, $permission);
    }

    public function membershipAllows(Membership $membership, string $permission): bool
    {
        $resolved = $this->resolve($membership);

        return $resolved['owner'] || isset($resolved['codes'][$permission]);
    }

    public function isOwner(Membership $membership): bool
    {
        return $this->resolve($membership)['owner'];
    }

    /** @return list<string> */
    public function permissionsOf(Membership $membership): array
    {
        $resolved = $this->resolve($membership);

        return $resolved['owner'] ? array_keys((array) config('permissions.catalog')) : array_keys($resolved['codes']);
    }

    public function flush(): void
    {
        $this->cache = [];
    }

    /** @return array{owner: bool, codes: array<string, true>} */
    private function resolve(Membership $membership): array
    {
        if (isset($this->cache[$membership->id])) {
            return $this->cache[$membership->id];
        }

        $owner = DB::table('membership_roles')
            ->join('roles', 'roles.id', '=', 'membership_roles.role_id')
            ->where('membership_roles.company_id', $membership->company_id)
            ->where('membership_roles.membership_id', $membership->id)
            ->where('roles.is_owner', true)
            ->exists();

        $codes = DB::table('membership_roles')
            ->join('role_permissions', 'role_permissions.role_id', '=', 'membership_roles.role_id')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('membership_roles.company_id', $membership->company_id)
            ->where('membership_roles.membership_id', $membership->id)
            ->distinct()
            ->pluck('permissions.code')
            ->all();

        return $this->cache[$membership->id] = [
            'owner' => $owner,
            'codes' => array_fill_keys(array_map('strval', $codes), true),
        ];
    }
}
