<?php

namespace App\Core\Backup;

use Generator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PDO;
use PDOException;
use Throwable;

/**
 * Respaldos y recuperación (docs/operacion/respaldos.md). Solo se usa desde
 * la consola del servidor: no existe ninguna ruta web que lo invoque.
 *
 * @phpstan-import-type Manifest from BackupStore
 * @phpstan-import-type Connection from MysqlTools
 */
class BackupManager
{
    private ?BackupStore $store = null;

    public function store(): BackupStore
    {
        $path = (string) config('backup.path');
        $key = (string) config('backup.key_file');

        if ($path === '' || $key === '') {
            throw new BackupException('Define BACKUP_PATH y BACKUP_KEY_FILE (docs/operacion/respaldos.md).');
        }

        return $this->store ??= new BackupStore($path, $key, array_values(array_filter([
            base_path(), public_path(), ...array_column((array) config('filesystems.disks'), 'root'),
        ])));
    }

    // ---------------------------------------------------------------- Crear

    /**
     * @param  'full'|'database'|'files'|'prerestore'  $type
     * @param  Connection|null  $connection
     * @return Manifest
     */
    public function create(string $type = 'full', ?array $connection = null): array
    {
        $store = $this->store();

        return $store->locked(function () use ($store, $type, $connection): array {
            $id = gmdate('Ymd\THis\Z')."-{$type}-".bin2hex(random_bytes(4));
            $partial = $store->root.'/.partial-'.$id;

            try {
                if (! mkdir($partial, 0700)) {
                    throw new BackupException('No se pudo crear la carpeta del respaldo.');
                }

                $manifest = $this->build($id, $type, $partial, $connection ?? $this->connection((string) config('backup.connection')));
                $store->writeManifest($partial, $manifest);

                if (file_exists($store->dir($id)) || ! rename($partial, $store->dir($id))) {
                    throw new BackupException('No se pudo publicar el respaldo.');
                }

                $store->log('create', true, ['id' => $id, 'bytes' => array_sum(array_column($manifest['parts'], 'bytes'))]);
            } catch (Throwable $e) {
                if (is_dir($partial)) {
                    Paths::deleteTree($partial);
                }
                $store->log('create', false, ['id' => $id, 'error' => $e->getMessage()]);
                throw $e;
            }

            return $manifest;
        });
    }

    /**
     * @param  Connection  $connection
     * @return Manifest
     */
    private function build(string $id, string $type, string $dir, array $connection): array
    {
        $key = $this->store()->key();
        $parts = [];
        $database = $files = $config = null;
        $source = ['database' => '', 'host' => '', 'version' => '', 'server_uuid' => ''];
        $migrations = [];
        $open = fn (string $part) => new EncryptedWriter("{$dir}/{$part}.enc", $key, "{$id}/{$part}");

        if ($type !== 'files') {
            $pdo = $this->pdo($connection);
            $source = ['database' => $connection['database'], 'host' => $connection['host']] + $this->identity($pdo);
            $migrations = $this->migrations($pdo);
            $writer = $open('database');
            $inspector = new DumpInspector;

            try {
                $this->tools()->dump($connection, function (string $data) use ($writer, $inspector): void {
                    $writer->write($data);
                    $inspector->feed($data);
                });
            } catch (Throwable $e) {
                $writer->abort();
                throw $e;
            }

            $database = $inspector->result();
            $parts['database'] = ['file' => 'database.enc'] + $writer->finish();

            if ($database['tables'] === [] && $type !== 'prerestore') {
                throw new BackupException('El volcado no contiene tablas: no es un respaldo válido.');
            }
        }

        if ($type === 'full' || $type === 'files') {
            foreach (['files' => (array) config('backup.files'), 'config' => (array) config('backup.config_files')] as $part => $sources) {
                if ($sources === []) {
                    continue;
                }
                /** @var array<string, string> $sources */
                $writer = $open($part);
                try {
                    $summary = Tar::write($sources, $writer->write(...));
                } catch (Throwable $e) {
                    $writer->abort();
                    throw $e;
                }
                $part === 'files' ? $files = $summary : $config = $summary;
                $parts[$part] = ['file' => "{$part}.enc"] + $writer->finish();
            }
        }

        return [
            'format' => 1, 'id' => $id, 'type' => $type, 'created_at' => gmdate('c'), 'status' => 'complete', 'key_id' => KeyFile::id($key),
            'source' => $source,
            'app' => ['name' => (string) config('app.name'), 'environment' => (string) app()->environment(), 'commit' => $this->commit(), 'php' => PHP_VERSION, 'migrations' => $migrations],
            'parts' => $parts, 'database' => $database, 'files' => $files, 'config' => $config,
        ];
    }

    // ---------------------------------------------------------------- Verificar

    /** @return Manifest */
    public function verify(string $id, ?BackupStore $store = null): array
    {
        $store ??= $this->store();

        try {
            $manifest = $store->manifest($id);

            foreach ($manifest['parts'] as $name => $part) {
                $path = $store->dir($id).'/'.basename($part['file']);

                if (! is_file($path) || filesize($path) !== $part['bytes'] || ! hash_equals($part['sha256'], (string) hash_file('sha256', $path))) {
                    throw new BackupException("La parte '{$name}' falta o su huella no coincide: respaldo dañado.");
                }

                $plain = hash_init('sha256');
                $inspector = new DumpInspector;
                $chunks = (function () use ($store, $id, $name, $path, $plain, $inspector): Generator {
                    foreach (EncryptedReader::read($path, $store->key(), "{$id}/{$name}") as $chunk) {
                        hash_update($plain, $chunk);
                        if ($name === 'database') {
                            $inspector->feed($chunk);
                        }
                        yield $chunk;
                    }
                })();

                if ($name === 'database') {
                    foreach ($chunks as $_) {
                        // Recorre todo el contenido: descifra, descomprime y calcula huellas.
                    }
                    $this->assertSame($manifest['database'] ?? [], $inspector->result(), 'el contenido de la base');
                } else {
                    $tree = Tar::read($chunks, null);
                    $this->assertTree($name === 'files' ? $manifest['files'] : $manifest['config'], $tree, $name);
                }

                if (! hash_equals($part['plain_sha256'], hash_final($plain))) {
                    throw new BackupException("El contenido de '{$name}' no coincide con su huella.");
                }
            }

            $store->recordVerification($id, true, 'Firma, huellas, descifrado y contenido correctos');
            $store->log('verify', true, ['id' => $id]);

            return $manifest;
        } catch (Throwable $e) {
            if (is_dir($store->dir($id))) {
                $store->recordVerification($id, false, $e->getMessage());
            }
            $store->log('verify', false, ['id' => $id, 'error' => $e->getMessage()]);
            throw $e;
        }
    }

    // ---------------------------------------------------------------- Restaurar

    /** Frase exacta que autoriza vaciar un destino que ya tiene tablas. */
    public static function authorizationPhrase(string $id, string $database): string
    {
        return "AUTORIZO REEMPLAZAR {$database} CON {$id}";
    }

    /**
     * Restaura la base en un destino independiente y comprueba que sea idéntica.
     *
     * @param  Connection  $target
     * @return array{tables: int, rows: int, pre_restore: string|null}
     */
    public function restoreDatabase(string $id, array $target, bool $replace = false, ?string $authorization = null): array
    {
        $store = $this->store();
        $detail = ['id' => $id, 'target' => "{$target['host']}:{$target['port']}/{$target['database']}"];

        try {
            $manifest = $this->verify($id);

            if ($manifest['database'] === null) {
                throw new BackupException('Este respaldo no incluye la base de datos.');
            }

            $pdo = $this->assertSafeTarget($target, $manifest);
            $preRestore = null;

            if (($existing = $this->objects($pdo)) !== []) {
                if (! $replace || ! hash_equals(self::authorizationPhrase($id, $target['database']), (string) $authorization)) {
                    throw new BackupException('El destino no está vacío y no se autorizó reemplazarlo. No se modificó nada.');
                }

                $preRestore = $this->create('prerestore', $target)['id'];
                $this->verify($preRestore);
                $this->dropAll($pdo, $existing);
                $store->log('replace-target', true, $detail + ['pre_restore' => $preRestore]);
            }

            $this->tools()->import($target, EncryptedReader::read($store->dir($id).'/database.enc', $store->key(), "{$id}/database"));
            $this->assertSame($manifest['database'], $this->fingerprint($target), 'la base restaurada');
            $result = ['tables' => count($manifest['database']['tables']), 'rows' => $manifest['database']['rows'], 'pre_restore' => $preRestore];
            $store->log('restore-database', true, $detail + $result);

            return $result;
        } catch (Throwable $e) {
            $store->log('restore-database', false, $detail + ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * Extrae archivos o configuración en una carpeta nueva y vacía.
     *
     * @param  'files'|'config'  $part
     * @return array{count: int, bytes: int, tree_sha256: string}
     */
    public function restoreFiles(string $id, string $part, string $destination): array
    {
        $store = $this->store();

        try {
            foreach ([base_path(), $store->root, ...array_filter(array_column((array) config('filesystems.disks'), 'root'))] as $protected) {
                if (Paths::isInside($destination, (string) $protected)) {
                    throw new BackupException('Los archivos se restauran en una carpeta independiente, no sobre la aplicación ni los respaldos.');
                }
            }

            if (is_dir($destination) && count(scandir($destination) ?: []) > 2) {
                throw new BackupException('La carpeta de destino no está vacía. No se modificó nada.');
            }

            $manifest = $this->verify($id);

            if (! isset($manifest['parts'][$part])) {
                throw new BackupException("Este respaldo no incluye '{$part}'.");
            }

            $tree = $this->extract($id, $part, $destination);
            $store->log("restore-{$part}", true, ['id' => $id, 'target' => $destination, 'count' => $tree['count']]);

            return $tree;
        } catch (Throwable $e) {
            $store->log("restore-{$part}", false, ['id' => $id, 'target' => $destination, 'error' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * Simulacro: recuperación completa en un entorno temporal, con conciliación.
     *
     * @return array{id: string, tables: int, rows: int, files: int, config: int, companies: int, reconciled: bool, seconds: float, original_unchanged: bool|null}
     */
    public function drill(string $id, bool $compareOriginal = false): array
    {
        $store = $this->store();
        $started = microtime(true);
        $work = $store->root.'/.drill-'.bin2hex(random_bytes(6));
        $ephemeral = null;

        try {
            $original = $this->connection((string) config('backup.connection'));
            $before = $compareOriginal ? $this->fingerprint($original) : null;

            if (config('backup.drill_mode') === 'ephemeral') {
                $ephemeral = new EphemeralMysql($this->tools(), $store->root.'/.tmp');
                $target = $ephemeral->start();
            } else {
                $target = $this->connection((string) config('backup.restore_connection'));
            }

            $manifest = $store->manifest($id);
            $database = $manifest['database'] !== null ? $this->restoreDatabase($id, $target) : ['tables' => 0, 'rows' => 0];
            $files = isset($manifest['parts']['files']) ? $this->extract($id, 'files', "{$work}/files")['count'] : 0;
            $config = isset($manifest['parts']['config']) ? $this->extract($id, 'config', "{$work}/config")['count'] : 0;
            [$companies, $reconciled] = $manifest['database'] !== null ? $this->reconcile($target) : [0, true];

            if (! $reconciled) {
                throw new BackupException('La base restaurada no concilia: revisa business:reconcile.');
            }

            $unchanged = $before !== null ? $before === $this->fingerprint($original) : null;
            $report = ['id' => $id, 'tables' => $database['tables'], 'rows' => $database['rows'], 'files' => $files, 'config' => $config, 'companies' => $companies,
                'reconciled' => $reconciled, 'seconds' => round(microtime(true) - $started, 1), 'original_unchanged' => $unchanged];
            $store->log('drill', true, $report);

            return $report;
        } catch (Throwable $e) {
            $store->log('drill', false, ['id' => $id, 'error' => $e->getMessage()]);
            throw $e;
        } finally {
            $ephemeral?->destroy();
            if (is_dir($work)) {
                Paths::deleteTree($work);
            }
        }
    }

    /** @return array{count: int, bytes: int, tree_sha256: string} */
    private function extract(string $id, string $part, string $destination): array
    {
        $store = $this->store();

        if (! is_dir($destination) && ! mkdir($destination, 0700, true)) {
            throw new BackupException('No se pudo crear la carpeta de destino.');
        }

        Tar::read(EncryptedReader::read($store->dir($id)."/{$part}.enc", $store->key(), "{$id}/{$part}"), $destination);

        // Se comprueba lo que quedó en el disco, no lo que se leyó.
        $written = [];
        foreach (array_diff(scandir($destination) ?: [], ['.', '..']) as $name) {
            $written[$name] = $destination.'/'.$name;
        }

        $tree = Tar::write($written, function (string $_): void {});
        $manifest = $store->manifest($id);
        $this->assertTree($part === 'files' ? $manifest['files'] : $manifest['config'], $tree, $part);

        return ['count' => $tree['count'], 'bytes' => $tree['bytes'], 'tree_sha256' => $tree['tree_sha256']];
    }

    // ---------------------------------------------------------------- Retención, copia externa y vigilancia

    /** @return list<array{id: string, reason: string}> respaldos que la política no conserva */
    public function expired(): array
    {
        $store = $this->store();
        $byType = [];

        foreach ($store->ids() as $id) {
            if (($store->lastVerification($id)['ok'] ?? false) === true) {
                $byType[explode('-', $id)[1]][] = $id;
            }
        }

        /** @var array{last: int, daily: int, weekly: int, monthly: int} $rules */
        $rules = (array) config('backup.retention');
        $expired = [];

        foreach ($byType as $ids) {
            foreach (array_diff($ids, Retention::keep($ids, $rules)) as $id) {
                $expired[] = ['id' => $id, 'reason' => 'fuera de la política de retención'];
            }
        }

        return $expired;
    }

    /** @return list<string> */
    public function prune(): array
    {
        $store = $this->store();

        return $store->locked(function () use ($store): array {
            $removed = [];

            foreach ($this->expired() as ['id' => $id]) {
                $store->manifest($id); // solo se elimina lo que es un respaldo propio y firmado
                Paths::deleteTree($store->dir($id));
                $store->log('prune', true, ['id' => $id]);
                $removed[] = $id;
            }

            return $removed;
        });
    }

    /** Copia un respaldo verificado a la segunda ubicación y vuelve a verificarlo allí. */
    public function copyOffsite(string $id): string
    {
        $store = $this->store();
        $path = (string) config('backup.offsite_path');

        if ($path === '' || Paths::isInside($path, $store->root) || Paths::isInside($store->root, $path)) {
            throw new BackupException('Define BACKUP_OFFSITE_PATH en una ubicación distinta de los respaldos.');
        }

        try {
            $this->verify($id);
            $offsite = new BackupStore($path, (string) config('backup.key_file'), [base_path(), public_path()]);

            if (! is_dir($offsite->dir($id))) {
                $partial = $offsite->root.'/.partial-'.$id;
                if (is_dir($partial)) {
                    Paths::deleteTree($partial); // copia anterior interrumpida, nunca publicada
                }
                mkdir($partial, 0700);
                foreach (array_diff(scandir($store->dir($id)) ?: [], ['.', '..', 'verifications.jsonl']) as $name) {
                    if (! copy($store->dir($id).'/'.$name, $partial.'/'.$name)) {
                        throw new BackupException("No se pudo copiar {$name} a la segunda ubicación.");
                    }
                }
                if (! rename($partial, $offsite->dir($id))) {
                    throw new BackupException('No se pudo publicar la segunda copia.');
                }
            }

            $this->verify($id, $offsite);
            $store->log('offsite', true, ['id' => $id, 'target' => $path]);

            return $offsite->dir($id);
        } catch (Throwable $e) {
            $store->log('offsite', false, ['id' => $id, 'error' => $e->getMessage()]);
            throw $e;
        }
    }

    /** @return list<string> problemas encontrados (vacío = todo en orden) */
    public function problems(): array
    {
        $problems = [];

        try {
            $store = $this->store();
            $latest = null;

            foreach ($store->ids() as $id) {
                if (str_contains($id, '-full-') && ($store->lastVerification($id)['ok'] ?? false) === true) {
                    $latest = $id;
                    break;
                }
            }

            $age = fn (string $id): float => (time() - (int) strtotime(substr($id, 0, 16))) / 3600;

            if ($latest === null) {
                $problems[] = 'No hay ningún respaldo completo verificado.';
            } elseif ($age($latest) > (int) config('backup.max_age_hours')) {
                $problems[] = sprintf('El último respaldo verificado tiene %.1f horas.', $age($latest));
            }

            $operations = $store->operations();

            if (in_array(false, array_column($operations, 'intact'), true)) {
                $problems[] = 'El historial de operaciones fue alterado.';
            }

            $drills = array_filter($operations, fn (array $o) => $o['operation'] === 'drill' && $o['ok'] === true);
            $lastDrill = $drills === [] ? null : strtotime((string) end($drills)['at']);

            if ($lastDrill === null || $lastDrill === false || time() - $lastDrill > (int) config('backup.drill_max_age_days') * 86400) {
                $problems[] = 'No hay un simulacro de recuperación reciente.';
            }

            $offsite = (string) config('backup.offsite_path');

            if ($offsite === '') {
                $problems[] = 'No hay una segunda ubicación configurada (BACKUP_OFFSITE_PATH).';
            } elseif ($latest !== null && ! is_dir("{$offsite}/{$latest}")) {
                $problems[] = 'El último respaldo no está en la segunda ubicación.';
            } elseif ($this->sameVolume($offsite, $store->root)) {
                $problems[] = 'La segunda ubicación está en el mismo disco que los respaldos.';
            }
        } catch (BackupException $e) {
            $problems[] = $e->getMessage();
        }

        return $problems;
    }

    // ---------------------------------------------------------------- Apoyo

    /** @return Connection */
    public function connection(string $name): array
    {
        $config = (array) config("database.connections.{$name}");

        if (empty($config['username']) || empty($config['database'])) {
            throw new BackupException("La conexión '{$name}' no está configurada.");
        }

        return ['host' => (string) $config['host'], 'port' => (string) $config['port'], 'database' => (string) $config['database'],
            'username' => (string) $config['username'], 'password' => (string) ($config['password'] ?? '')];
    }

    /**
     * @param  Connection  $connection
     * @return array{structure_sha256: string, rows: int, tables: array<string, array{rows: int, sha256: string}>}
     */
    public function fingerprint(array $connection): array
    {
        $inspector = new DumpInspector;
        $this->tools()->dump($connection, $inspector->feed(...));

        return $inspector->result();
    }

    private function tools(): MysqlTools
    {
        return new MysqlTools((string) config('backup.mysql_bin'), $this->store()->root.'/.tmp');
    }

    /**
     * El destino nunca puede ser una base que use la aplicación.
     *
     * @param  Connection  $target
     * @param  Manifest  $manifest
     */
    private function assertSafeTarget(array $target, array $manifest): PDO
    {
        if (preg_match('/^[A-Za-z0-9_]+_restore$/', $target['database']) !== 1) {
            throw new BackupException('El nombre de la base de destino debe terminar en _restore.');
        }

        $pdo = $this->pdo($target);
        $identity = $this->identity($pdo);

        foreach (array_unique(['mysql', 'mysql_migrator', (string) config('database.default'), (string) config('backup.connection')]) as $name) {
            $config = (array) config("database.connections.{$name}");

            if (strcasecmp((string) ($config['database'] ?? ''), $target['database']) !== 0) {
                continue;
            }

            try {
                // Mismo nombre: se compara la identidad real del servidor, no el host escrito.
                $same = $this->identity($this->pdo($this->connection($name)))['server_uuid'] === $identity['server_uuid'];
            } catch (Throwable) {
                $same = true; // si no se puede descartar, se rechaza
            }

            if ($same) {
                throw new BackupException("El destino es la base que usa la aplicación ({$name}). Restauración rechazada.");
            }
        }

        $series = fn (string $v) => implode('.', array_slice(explode('.', $v), 0, 2));

        if (version_compare($series($identity['version']), $series($manifest['source']['version']), '<')) {
            throw new BackupException("MySQL de destino ({$identity['version']}) es anterior al del respaldo ({$manifest['source']['version']}).");
        }

        return $pdo;
    }

    /** @return list<array{name: string, type: string}> */
    private function objects(PDO $pdo): array
    {
        $rows = $pdo->query('SELECT TABLE_NAME, TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()');

        return $rows === false ? [] : array_map(fn (array $r) => ['name' => (string) $r[0], 'type' => (string) $r[1]], $rows->fetchAll(PDO::FETCH_NUM));
    }

    /** @param list<array{name: string, type: string}> $objects */
    private function dropAll(PDO $pdo, array $objects): void
    {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

        foreach ($objects as $object) {
            $name = str_replace('`', '``', $object['name']);
            $pdo->exec(($object['type'] === 'VIEW' ? 'DROP VIEW' : 'DROP TABLE')." `{$name}`");
        }

        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    /** @param Connection $c */
    private function pdo(array $c): PDO
    {
        try {
            return new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['database']};charset=utf8mb4", $c['username'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        } catch (PDOException $e) {
            throw new BackupException("No se pudo conectar a {$c['host']}:{$c['port']}/{$c['database']}: ".$e->getMessage(), 0, $e);
        }
    }

    /** @return array{version: string, server_uuid: string} */
    private function identity(PDO $pdo): array
    {
        $row = $pdo->query('SELECT VERSION(), @@server_uuid');
        $data = $row === false ? false : $row->fetch(PDO::FETCH_NUM);

        if (! is_array($data)) {
            throw new BackupException('No se pudo identificar el servidor MySQL.');
        }

        return ['version' => (string) $data[0], 'server_uuid' => (string) $data[1]];
    }

    /** @return list<string> */
    private function migrations(PDO $pdo): array
    {
        try {
            $rows = $pdo->query('SELECT migration FROM migrations ORDER BY migration');

            return $rows === false ? [] : array_map(strval(...), $rows->fetchAll(PDO::FETCH_COLUMN));
        } catch (PDOException) {
            return [];
        }
    }

    /**
     * @param  Connection  $target
     * @return array{0: int, 1: bool} empresas y si la conciliación no encontró diferencias
     */
    private function reconcile(array $target): array
    {
        $default = DB::getDefaultConnection();
        config(['database.connections.backup_drill' => array_merge((array) config('database.connections.mysql_restore'), $target)]);
        DB::purge('backup_drill');

        try {
            DB::setDefaultConnection('backup_drill');
            $companies = DB::table('companies')->count();

            return [$companies, $companies === 0 || Artisan::call('business:reconcile') === 0];
        } finally {
            DB::setDefaultConnection($default);
            DB::purge('backup_drill');
        }
    }

    private function commit(): string
    {
        $head = base_path('.git/HEAD');
        $ref = is_file($head) ? trim((string) file_get_contents($head)) : '';

        if (str_starts_with($ref, 'ref: ') && is_file(base_path('.git/'.substr($ref, 5)))) {
            return trim((string) file_get_contents(base_path('.git/'.substr($ref, 5))));
        }

        return $ref;
    }

    private function sameVolume(string $a, string $b): bool
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            return strtolower(substr($a, 0, 2)) === strtolower(substr($b, 0, 2));
        }

        return is_dir($a) && (stat($a)['dev'] ?? 0) === (stat($b)['dev'] ?? -1);
    }

    /**
     * @param  array<string, mixed>  $expected
     * @param  array<string, mixed>  $actual
     */
    private function assertSame(array $expected, array $actual, string $what): void
    {
        if (json_encode($expected) !== json_encode($actual)) {
            throw new BackupException("No coincide {$what} con el respaldo.");
        }
    }

    /**
     * @param  array{count: int, bytes: int, tree_sha256: string, skipped: list<string>}|null  $expected
     * @param  array{count: int, bytes: int, tree_sha256: string}  $actual
     */
    private function assertTree(?array $expected, array $actual, string $part): void
    {
        if ($expected === null || $expected['count'] !== $actual['count'] || $expected['bytes'] !== $actual['bytes'] || ! hash_equals($expected['tree_sha256'], $actual['tree_sha256'])) {
            throw new BackupException("Los archivos de '{$part}' no coinciden con el respaldo.");
        }
    }
}
