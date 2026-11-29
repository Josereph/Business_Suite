<?php

namespace App\Modules\Users\Services;

use App\Core\Audit\AuditLogger;
use App\Core\Authorization\Models\Role;
use App\Core\Authorization\PermissionCatalog;
use App\Core\Authorization\PermissionResolver;
use App\Core\Entitlements\EntitlementService;
use App\Core\Support\UserFacingException;
use App\Core\Tenancy\CompanyContext;
use App\Core\Tenancy\Models\Membership;
use App\Modules\Branches\Models\Branch;
use Illuminate\Support\Facades\DB;

/**
 * Roles, permisos y membresías de la empresa del contexto.
 *
 * Reglas (Fase 0 §6, prompt Fase 2 §9):
 * - Nadie concede permisos que no tiene.
 * - Solo un propietario puede conceder o retirar el rol propietario.
 * - Siempre queda al menos un propietario activo.
 */
class AccessService
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly PermissionResolver $permissions,
        private readonly PermissionCatalog $catalog,
        private readonly AuditLogger $audit,
        private readonly EntitlementService $entitlements,
    ) {}

    /**
     * @param  list<string>  $permissionCodes
     */
    public function createRole(string $name, ?string $description, array $permissionCodes): Role
    {
        $codes = $this->validCodes($permissionCodes);
        $this->assertActorHolds($codes);

        return DB::transaction(function () use ($name, $description, $codes): Role {
            $role = new Role;
            $role->fill(['name' => $name, 'description' => $description])->save();
            $this->syncRolePermissions($role, $codes);
            $this->audit->record('role.created', $role, null, ['name' => $name, 'permissions' => $codes]);

            return $role;
        });
    }

    /**
     * @param  list<string>  $permissionCodes
     */
    public function updateRole(Role $role, string $name, ?string $description, array $permissionCodes): Role
    {
        if ($role->is_owner) {
            throw new UserFacingException('El rol propietario siempre tiene todos los permisos y no se edita.');
        }

        $codes = $this->validCodes($permissionCodes);
        $before = $role->permissions()->pluck('code')->all();

        // Solo se exige poseer los permisos que se agregan o se quitan.
        $this->assertActorHolds(array_values(array_merge(array_diff($codes, $before), array_diff($before, $codes))));

        return DB::transaction(function () use ($role, $name, $description, $codes, $before): Role {
            $role->fill(['name' => $name, 'description' => $description])->save();
            $this->syncRolePermissions($role, $codes);
            $this->permissions->flush();
            $this->audit->record('role.updated', $role, ['permissions' => $before], ['name' => $name, 'permissions' => $codes]);

            return $role;
        });
    }

    public function deleteRole(Role $role): void
    {
        if ($role->is_owner) {
            throw new UserFacingException('El rol propietario no se puede eliminar.');
        }

        if ($role->memberships()->exists()) {
            throw new UserFacingException('El rol está asignado a usuarios. Reasígnalos antes de eliminarlo.');
        }

        if (DB::table('invitations')->where('company_id', $role->company_id)->where('role_id', $role->id)->whereNull('accepted_at')->whereNull('revoked_at')->exists()) {
            throw new UserFacingException('Hay invitaciones pendientes con este rol. Revócalas antes de eliminarlo.');
        }

        $this->assertActorHolds($role->permissions()->pluck('code')->all());

        DB::transaction(function () use ($role): void {
            $this->audit->record('role.deleted', $role, ['name' => $role->name], null);
            $role->permissions()->detach();
            $role->delete();
        });
    }

    /**
     * Cambia roles y sucursales de una membresía.
     *
     * @param  list<int>  $roleIds
     * @param  list<int>  $branchIds
     */
    public function updateMembership(Membership $membership, array $roleIds, bool $allBranches, array $branchIds): void
    {
        $roles = Role::query()->whereIn('id', $roleIds)->get();

        if ($roles->count() !== count(array_unique($roleIds)) || $roles->isEmpty()) {
            throw new UserFacingException('Selecciona al menos un rol válido.');
        }

        $branches = Branch::query()->whereIn('id', $branchIds)->where('status', Branch::ACTIVE)->pluck('id')->all();

        if (! $allBranches && count($branches) !== count(array_unique($branchIds))) {
            throw new UserFacingException('Hay sucursales no válidas en la selección.');
        }

        if (! $allBranches && $branches === []) {
            throw new UserFacingException('Asigna al menos una sucursal o todas.');
        }

        $currentRoles = $membership->roles()->get();
        $added = $roles->diff($currentRoles);
        $removed = $currentRoles->diff($roles);

        foreach ($added->merge($removed) as $role) {
            $this->assertActorCanGrantRole($role);
        }

        $this->assertActorHolds($this->codesOf($added->merge($removed)->all()));

        if ($removed->contains(fn (Role $r) => $r->is_owner) && $this->activeOwnerCount() <= 1) {
            throw new UserFacingException('Es el último propietario de la empresa. Asigna otro propietario antes de quitarle el rol.');
        }

        $before = [
            'roles' => $currentRoles->pluck('name')->all(),
            'all_branches' => $membership->all_branches,
            'branches' => $membership->branches()->pluck('branches.id')->all(),
        ];

        DB::transaction(function () use ($membership, $roles, $allBranches, $branches, $before): void {
            $companyId = $this->context->companyId();
            $membership->roles()->sync(array_fill_keys($roles->pluck('id')->all(), ['company_id' => $companyId]));
            $membership->forceFill(['all_branches' => $allBranches])->save();
            $membership->branches()->sync($allBranches ? [] : array_fill_keys($branches, ['company_id' => $companyId]));
            $this->permissions->flush();

            $this->audit->record('membership.updated', $membership, $before, [
                'roles' => $roles->pluck('name')->all(),
                'all_branches' => $allBranches,
                'branches' => $allBranches ? [] : $branches,
            ]);
        });
    }

    public function suspend(Membership $membership, string $reason): void
    {
        $actor = $this->context->membership();

        if ($actor !== null && $actor->id === $membership->id) {
            throw new UserFacingException('No puedes suspender tu propio acceso.');
        }

        if ($this->permissions->isOwner($membership)) {
            if ($actor === null || ! $this->permissions->isOwner($actor)) {
                throw new UserFacingException('Solo un propietario puede suspender a otro propietario.');
            }

            if ($this->activeOwnerCount() <= 1) {
                throw new UserFacingException('Es el último propietario de la empresa.');
            }
        }

        DB::transaction(function () use ($membership, $reason): void {
            $membership->forceFill(['status' => Membership::STATUS_SUSPENDED])->save();
            // Cierra sus sesiones abiertas: el middleware ya le negaría el acceso, esto lo hace inmediato.
            DB::table('sessions')->where('user_id', $membership->user_id)->delete();
            $this->audit->record('membership.suspended', $membership, ['status' => 'active'], ['status' => 'suspended'], $reason);
        });
    }

    public function reactivate(Membership $membership): void
    {
        if ($membership->isActive()) {
            return;
        }

        $this->entitlements->assertCanAdd('users.max', $this->seatsInUse());

        DB::transaction(function () use ($membership): void {
            $membership->forceFill(['status' => Membership::STATUS_ACTIVE])->save();
            $this->audit->record('membership.reactivated', $membership, ['status' => 'suspended'], ['status' => 'active']);
        });
    }

    /** Usuarios que ocupan plaza: membresías activas + invitaciones pendientes. */
    public function seatsInUse(): int
    {
        $companyId = $this->context->companyId();

        return DB::table('memberships')->where('company_id', $companyId)->where('status', Membership::STATUS_ACTIVE)->count()
            + DB::table('invitations')->where('company_id', $companyId)
                ->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->count();
    }

    public function activeOwnerCount(): int
    {
        return DB::table('memberships')
            ->join('membership_roles', 'membership_roles.membership_id', '=', 'memberships.id')
            ->join('roles', 'roles.id', '=', 'membership_roles.role_id')
            ->where('memberships.company_id', $this->context->companyId())
            ->where('memberships.status', Membership::STATUS_ACTIVE)
            ->where('roles.is_owner', true)
            ->distinct()
            ->count('memberships.id');
    }

    public function assertActorCanGrantRole(Role $role): void
    {
        $actor = $this->context->membership();

        if ($role->is_owner && ($actor === null || ! $this->permissions->isOwner($actor))) {
            throw new UserFacingException('Solo un propietario puede conceder o retirar el rol propietario.');
        }

        if (! $role->is_owner) {
            $this->assertActorHolds($role->permissions()->pluck('code')->all());
        }
    }

    /**
     * @param  list<string>  $codes
     */
    public function assertActorHolds(array $codes): void
    {
        $actor = $this->context->membership();

        if ($actor === null) {
            throw new UserFacingException('Operación no permitida.', 403);
        }

        $missing = array_values(array_filter($codes, fn (string $code) => ! $this->permissions->membershipAllows($actor, $code)));

        if ($missing !== []) {
            throw new UserFacingException('No puedes conceder ni retirar permisos que no tienes: '.implode(', ', $missing).'.', 403);
        }
    }

    /**
     * @param  list<string>  $codes
     * @return list<string>
     */
    private function validCodes(array $codes): array
    {
        $catalog = $this->catalog->all();
        $codes = array_values(array_unique($codes));

        foreach ($codes as $code) {
            if (! array_key_exists($code, $catalog)) {
                throw new UserFacingException("Permiso desconocido: {$code}.");
            }
        }

        return $codes;
    }

    /**
     * @param  list<string>  $codes
     */
    private function syncRolePermissions(Role $role, array $codes): void
    {
        $ids = $this->catalog->ids($codes);
        $role->permissions()->sync(array_fill_keys(array_values($ids), ['company_id' => $role->company_id]));
    }

    /**
     * @param  array<int, Role>  $roles
     * @return list<string>
     */
    private function codesOf(array $roles): array
    {
        $codes = [];

        foreach ($roles as $role) {
            if (! $role->is_owner) {
                $codes = array_merge($codes, $role->permissions()->pluck('code')->all());
            }
        }

        return array_values(array_unique($codes));
    }
}
