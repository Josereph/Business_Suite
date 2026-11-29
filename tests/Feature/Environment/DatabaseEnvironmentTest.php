<?php

namespace Tests\Feature\Environment;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Verifica que las pruebas corren sobre el motor y la configuración aprobados
 * (Fase 0, D4): MySQL 8.4 LTS, InnoDB, modo estricto, UTC y utf8mb4.
 */
class DatabaseEnvironmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_runs_on_mysql_8_4(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());

        $version = (string) DB::scalar('SELECT VERSION()');
        $this->assertMatchesRegularExpression('/^8\.4\.\d+/', $version, "Se esperaba MySQL 8.4.x, se obtuvo {$version}");
    }

    public function test_session_uses_utc_and_strict_mode(): void
    {
        $this->assertSame('+00:00', DB::scalar('SELECT @@session.time_zone'));

        $sqlMode = (string) DB::scalar('SELECT @@session.sql_mode');
        $this->assertStringContainsString('STRICT_TRANS_TABLES', $sqlMode);
        $this->assertStringContainsString('NO_ZERO_DATE', $sqlMode);
        $this->assertStringContainsString('ERROR_FOR_DIVISION_BY_ZERO', $sqlMode);
    }

    public function test_all_tables_use_innodb_and_utf8mb4(): void
    {
        $tables = DB::select(
            'SELECT TABLE_NAME AS name, ENGINE AS engine, TABLE_COLLATION AS collation
               FROM information_schema.TABLES
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = ?',
            ['BASE TABLE'],
        );

        $this->assertNotEmpty($tables, 'Las migraciones no crearon tablas');

        foreach ($tables as $table) {
            $this->assertSame('InnoDB', $table->engine, "Tabla {$table->name} no es InnoDB");
            $this->assertStringStartsWith('utf8mb4', $table->collation, "Tabla {$table->name} no es utf8mb4");
        }
    }

    public function test_strict_mode_rejects_out_of_range_values(): void
    {
        DB::statement('CREATE TEMPORARY TABLE env_probe (amount DECIMAL(19,2) NOT NULL)');

        $this->expectException(QueryException::class);
        DB::insert('INSERT INTO env_probe (amount) VALUES (?)', ['99999999999999999999999.99']);
    }
}
