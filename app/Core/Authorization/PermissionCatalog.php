<?php

namespace App\Core\Authorization;

use App\Core\Authorization\Models\Permission;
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

    /** Sincroniza la tabla permissions con config/permissions.php. No borra permisos en uso. */
    public function sync(): int
    {
        $count = 0;

        foreach ($this->all() as $code => [$module, $description]) {
            Permission::query()->updateOrCreate(['code' => $code], ['module' => $module, 'description' => $description]);
            $count++;
        }

        return $count;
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
