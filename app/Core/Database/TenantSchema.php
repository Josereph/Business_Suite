<?php

namespace App\Core\Database;

use Illuminate\Database\Schema\Blueprint;

/**
 * Convenciones de esquema multiempresa (Fase 0, sección 4 "Integridad por empresa").
 *
 * - Toda tabla de empresa lleva company_id con FK a companies.
 * - Toda tabla de empresa referenciable declara UNIQUE (company_id, id).
 * - Las hijas referencian a sus padres con FK compuestas (company_id, x_id),
 *   de modo que MySQL rechaza relacionar registros de empresas distintas.
 *
 * tests/Feature/Architecture/SchemaConventionsTest verifica estas reglas sobre el esquema real.
 */
final class TenantSchema
{
    /** Columna company_id + UNIQUE (company_id, id) para tablas referenciables. */
    public static function company(Blueprint $table, bool $referenceable = true): void
    {
        $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();

        if ($referenceable) {
            $table->unique(['company_id', 'id']);
        }
    }

    /** FK compuesta (company_id, $column) → $on(company_id, id). */
    public static function foreign(Blueprint $table, string $column, string $on, string $onDelete = 'restrict'): void
    {
        $fk = $table->foreign(['company_id', $column])->references(['company_id', 'id'])->on($on);

        match ($onDelete) {
            'cascade' => $fk->cascadeOnDelete(),
            default => $fk->restrictOnDelete(),
        };
    }
}
