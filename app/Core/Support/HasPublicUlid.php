<?php

namespace App\Core\Support;

use Illuminate\Database\Eloquent\Concerns\HasUlids;

/**
 * Identificador público ULID (columna `ulid`) para URLs y API; la clave
 * interna sigue siendo BIGINT y nunca se expone (Fase 0, convenciones).
 */
trait HasPublicUlid
{
    use HasUlids;

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }
}
