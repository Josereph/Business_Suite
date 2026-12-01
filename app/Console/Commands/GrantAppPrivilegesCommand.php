<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Aplica los privilegios por tabla del usuario de la aplicación (ADR 0004).
 *
 * El usuario de la aplicación recibe SELECT, INSERT, UPDATE y DELETE en cada
 * tabla, salvo en las tablas de solo inserción (auditoría), donde solo
 * recibe SELECT e INSERT. Se ejecuta con la conexión del migrador, que
 * necesita GRANT OPTION, después de cada migración (`composer migrate`).
 */
class GrantAppPrivilegesCommand extends Command
{
    /** Tablas en las que la aplicación solo inserta y lee. */
    public const APPEND_ONLY = [
        'audit_log', 'platform_audit_log', 'auth_events', 'subscription_status_history',
        'stock_movements', 'financial_movements', 'price_history', 'tax_rate_history',
        'payment_allocations', 'supplier_payment_allocations',
    ];

    protected $signature = 'db:grant-app {--connection=mysql_migrator} {--app-user= : usuario de la aplicación (por defecto DB_USERNAME)} {--host=localhost}';

    protected $description = 'Concede al usuario de la aplicación privilegios por tabla (auditoría solo inserción)';

    public function handle(): int
    {
        $connection = DB::connection((string) $this->option('connection'));
        $appUser = (string) ($this->option('app-user') ?: config('database.connections.mysql.username'));
        $host = (string) $this->option('host');
        $database = $connection->getDatabaseName();

        if (! preg_match('/^[A-Za-z0-9_]+$/', $appUser) || ! preg_match('/^[A-Za-z0-9_.%-]+$/', $host) || ! preg_match('/^[A-Za-z0-9_]+$/', $database)) {
            $this->error('Nombre de usuario, host o base no válido.');

            return self::FAILURE;
        }

        $account = "'{$appUser}'@'{$host}'";
        $tables = array_map(fn ($row) => (string) array_values((array) $row)[0], $connection->select('SHOW FULL TABLES WHERE Table_type = ?', ['BASE TABLE']));

        // Los privilegios a nivel de base anularían las restricciones por tabla.
        $connection->statement("REVOKE IF EXISTS SELECT, INSERT, UPDATE, DELETE ON `{$database}`.* FROM {$account}");

        foreach ($tables as $table) {
            if (! preg_match('/^[A-Za-z0-9_]+$/', $table)) {
                continue;
            }

            $connection->statement("REVOKE IF EXISTS ALL PRIVILEGES ON `{$database}`.`{$table}` FROM {$account}");
            $privileges = in_array($table, self::APPEND_ONLY, true) ? 'SELECT, INSERT' : 'SELECT, INSERT, UPDATE, DELETE';
            $connection->statement("GRANT {$privileges} ON `{$database}`.`{$table}` TO {$account}");
        }

        $this->info(sprintf('Privilegios aplicados a %s en %d tablas (%d de solo inserción).', $account, count($tables), count(array_intersect($tables, self::APPEND_ONLY))));

        return self::SUCCESS;
    }
}
