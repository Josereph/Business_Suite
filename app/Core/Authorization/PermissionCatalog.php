<?php

namespace App\Core\Authorization;

use App\Core\Authorization\Models\Permission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Catálogo global de permisos y expansión de patrones de las plantillas de rol.
 */
class PermissionCatalog
{
    /** @return array<string, array{0: string, 1: string}> */
    public function all(): array
    {
        /** @var array<string, array{0: string, 1: string}> */
        return (array) config('permissions.catalog');
    }

    /**
     * @param  list<string>  $patterns  códigos exactos, "*" o prefijos con comodín ("branches.*")
     * @return list<string>
     */
    public function expand(array $patterns): array
    {
        $codes = array_keys($this->all());

        return array_values(array_filter($codes, function (string $code) use ($patterns): bool {
            foreach ($patterns as $pattern) {
                if (Str::is($pattern, $code)) {
                    return true;
                }
            }

            return false;
        }));
    }

    /**
     * Sincroniza la tabla permissions con config/permissions.php. No borra permisos en uso.
     *
     * @return list<string> códigos creados en esta sincronización (nuevos en el catálogo)
     */
    public function sync(): array
    {
        $created = [];

        foreach ($this->all() as $code => [$module, $description]) {
            $permission = Permission::query()->updateOrCreate(['code' => $code], ['module' => $module, 'description' => $description]);

            if ($permission->wasRecentlyCreated) {
                $created[] = $code;
            }
        }

        return $created;
    }

    /**
     * Concede los permisos recién creados a los roles de cada empresa que
     * provienen de una plantilla que los incluye. No vuelve a conceder
     * permisos existentes que una empresa haya quitado a propósito.
     *
     * @param  list<string>  $newCodes
     */
    public function grantNewToTemplateRoles(array $newCodes): int
    {
        if ($newCodes === []) {
            return 0;
        }

        $granted = 0;
        $ids = $this->ids($newCodes);

        foreach ((array) config('permissions.role_templates') as $templateCode => $template) {
            if (($template['is_owner'] ?? false) === true) {
                continue;
            }

            $codes = array_values(array_intersect($this->expand($template['permissions']), $newCodes));

            if ($codes === []) {
                continue;
            }

            $roles = DB::table('roles')->where('template_code', $templateCode)->get(['id', 'company_id']);

            foreach ($roles as $role) {
                foreach ($codes as $code) {
                    $granted += DB::table('role_permissions')->insertOrIgnore([
                        'company_id' => $role->company_id,
                        'role_id' => $role->id,
                        'permission_id' => $ids[$code],
                    ]);
                }
            }
        }

        return $granted;
    }

    /**
     * @param  list<string>  $codes
     * @return array<string, int> code => id
     */
    public function ids(array $codes): array
    {
        /** @var array<string, int> */
        return Permission::query()->whereIn('code', $codes)->pluck('id', 'code')->all();
    }
}
