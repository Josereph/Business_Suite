<?php

namespace Tests\Feature\Architecture;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Prueba de esquema (Fase 0 §5): falla si una tabla de empresa no tiene
 * company_id, su índice, o si referencia otra tabla de empresa sin FK
 * compuesta (company_id, x_id). Se evalúa sobre el esquema real de MySQL.
 */
class SchemaConventionsTest extends TestCase
{
    use RefreshDatabase;

    /** Tablas globales (sin company_id) aprobadas en la Fase 0. Agregar una aquí exige justificarla. */
    private const PLATFORM_TABLES = [
        'migrations', 'users', 'password_reset_tokens', 'sessions', 'cache', 'cache_locks',
        'jobs', 'job_batches', 'failed_jobs',
        'plans', 'features', 'plan_features', 'permissions', 'companies',
        'platform_audit_log', 'auth_events',
    ];

    /** Columnas *_id sin FK, justificadas. */
    private const UNREFERENCED_ID_COLUMNS = [
        'audit_log.subject_id', // referencia polimórfica (subject_type + subject_id)
        // Libros de kardex y dinero: origen polimórfico tipado por constantes; la
        // conciliación (business:reconcile) verifica que cada origen exista.
        'stock_movements.source_id',
        'financial_movements.source_id',
    ];

    public function test_every_business_table_follows_tenant_conventions(): void
    {
        $violations = [];
        $companyTables = [];

        foreach ($this->tables() as $table) {
            if (in_array($table, self::PLATFORM_TABLES, true)) {
                continue;
            }

            $columns = $this->columns($table);

            if (! in_array('company_id', $columns, true)) {
                $violations[] = "{$table}: no tiene company_id ni está en la lista de tablas de plataforma";

                continue;
            }

            $companyTables[] = $table;

            if (! $this->hasIndexStartingWith($table, 'company_id')) {
                $violations[] = "{$table}: ningún índice empieza por company_id";
            }

            if (! $this->hasForeignKey($table, ['company_id'], 'companies')) {
                $violations[] = "{$table}: company_id sin FK a companies";
            }
        }

        $foreignKeys = $this->foreignKeys();

        foreach ($companyTables as $table) {
            foreach ($this->columns($table) as $column) {
                if ($column === 'company_id' || ! str_ends_with($column, '_id') || in_array("{$table}.{$column}", self::UNREFERENCED_ID_COLUMNS, true)) {
                    continue;
                }

                $fks = array_filter($foreignKeys, fn (array $fk) => $fk['table'] === $table && in_array($column, $fk['columns'], true));

                if ($fks === []) {
                    $violations[] = "{$table}.{$column}: sin clave foránea";

                    continue;
                }

                foreach ($fks as $fk) {
                    // Si apunta a una tabla de empresa, la FK debe ser compuesta con company_id.
                    if (in_array($fk['references'], $companyTables, true) && $fk['columns'] !== ['company_id', $column]) {
                        $violations[] = "{$table}.{$column} → {$fk['references']}: debe ser FK compuesta (company_id, {$column})";
                    }
                }
            }
        }

        // Toda tabla de empresa referenciada declara UNIQUE (company_id, id).
        foreach ($foreignKeys as $fk) {
            if (count($fk['columns']) === 2 && ! $this->hasUniqueIndex($fk['references'], ['company_id', 'id'])) {
                $violations[] = "{$fk['references']}: le falta UNIQUE (company_id, id)";
            }
        }

        $this->assertSame([], array_values(array_unique($violations)), "Violaciones de convenciones multiempresa:\n".implode("\n", $violations));
    }

    public function test_money_and_quantity_columns_never_use_floating_point(): void
    {
        $floats = DB::select(
            "SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND DATA_TYPE IN ('float', 'double', 'real')"
        );

        $this->assertSame([], array_map(fn ($r) => "{$r->t}.{$r->c}", $floats), 'Hay columnas de punto flotante.');
    }

    /** @return list<string> */
    private function tables(): array
    {
        return array_map(fn ($r) => (string) $r->name, DB::select(
            "SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME"
        ));
    }

    /** @return list<string> */
    private function columns(string $table): array
    {
        return array_map(fn ($r) => (string) $r->name, DB::select(
            'SELECT COLUMN_NAME AS name FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
            [$table],
        ));
    }

    private function hasIndexStartingWith(string $table, string $column): bool
    {
        return DB::table('information_schema.STATISTICS')
            ->whereRaw('TABLE_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', $table)->where('SEQ_IN_INDEX', 1)->where('COLUMN_NAME', $column)
            ->exists();
    }

    /** @param list<string> $columns */
    private function hasUniqueIndex(string $table, array $columns): bool
    {
        $indexes = DB::select(
            'SELECT INDEX_NAME AS name, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS cols
               FROM information_schema.STATISTICS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND NON_UNIQUE = 0
              GROUP BY INDEX_NAME',
            [$table],
        );

        foreach ($indexes as $index) {
            if ($index->cols === implode(',', $columns)) {
                return true;
            }
        }

        return false;
    }

    /** @param list<string> $columns */
    private function hasForeignKey(string $table, array $columns, string $references): bool
    {
        foreach ($this->foreignKeys() as $fk) {
            if ($fk['table'] === $table && $fk['columns'] === $columns && $fk['references'] === $references) {
                return true;
            }
        }

        return false;
    }

    /** @return list<array{table: string, columns: list<string>, references: string}> */
    private function foreignKeys(): array
    {
        static $cache = null;

        if ($cache !== null) {
            return $cache;
        }

        $rows = DB::select(
            'SELECT TABLE_NAME AS t, CONSTRAINT_NAME AS n, REFERENCED_TABLE_NAME AS r,
                    GROUP_CONCAT(COLUMN_NAME ORDER BY ORDINAL_POSITION) AS cols
               FROM information_schema.KEY_COLUMN_USAGE
              WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL
              GROUP BY TABLE_NAME, CONSTRAINT_NAME, REFERENCED_TABLE_NAME'
        );

        return $cache = array_map(fn ($r) => [
            'table' => (string) $r->t,
            'columns' => explode(',', (string) $r->cols),
            'references' => (string) $r->r,
        ], $rows);
    }
}
