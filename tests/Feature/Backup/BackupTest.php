<?php

namespace Tests\Feature\Backup;

use App\Core\Backup\BackupException;
use App\Core\Backup\BackupManager;
use App\Core\Backup\BackupStore;
use App\Core\Backup\EncryptedReader;
use App\Core\Backup\EncryptedWriter;
use App\Core\Backup\EphemeralMysql;
use App\Core\Backup\KeyFile;
use App\Core\Backup\MysqlTools;
use App\Core\Backup\Paths;
use App\Core\Backup\Retention;
use App\Core\Backup\Tar;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use PDO;
use Symfony\Component\Process\Process;
use Tests\Support\BuildsBusinessScenario;
use Tests\TestCase;

/**
 * Respaldo y recuperación reales: mysqldump, cifrado y restauración en otra
 * base. Los datos se confirman en la base de PRUEBAS (mysqldump usa otra
 * conexión) y por eso se migra antes y después. Nada toca la de desarrollo.
 */
class BackupTest extends TestCase
{
    use BuildsBusinessScenario;

    private string $work;

    private ?EphemeralMysql $server = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->work = sys_get_temp_dir().DIRECTORY_SEPARATOR.'bs-backup-test-'.bin2hex(random_bytes(5));
        mkdir($this->work.'/secrets', 0700, true);
        mkdir($this->work.'/data/empresa-á/'.str_repeat('carpeta-larga-', 9), 0700, true);
        file_put_contents($this->work.'/data/empresa-á/'.str_repeat('carpeta-larga-', 9).'/documento ñ.bin', random_bytes(200000));
        file_put_contents($this->work.'/data/vacio.txt', '');
        file_put_contents($this->work.'/data/nota.txt', 'contenido privado');
        file_put_contents($this->work.'/env', 'APP_KEY=secreto-de-prueba');
        KeyFile::create($this->work.'/secrets/backup.key');

        config([
            'backup.path' => $this->work.'/backups', 'backup.key_file' => $this->work.'/secrets/backup.key', 'backup.offsite_path' => '',
            'backup.connection' => 'mysql', 'backup.files' => ['storage/app' => $this->work.'/data'], 'backup.config_files' => ['.env' => $this->work.'/env'],
            'backup.mysql_bin' => (string) (getenv('BACKUP_TEST_MYSQL_BIN') ?: $this->localBin()),
            'backup.alert_email' => null,
        ]);
        Artisan::call('migrate:fresh', ['--force' => true]);
        Artisan::call('business:sync-catalog');
    }

    protected function tearDown(): void
    {
        $this->server?->destroy();
        RefreshDatabaseState::$migrated = false;
        Paths::deleteTree($this->work);
        parent::tearDown();
    }

    private function localBin(): string
    {
        $bin = (string) getenv('USERPROFILE').'\\devtools\\mysql\\bin';

        return is_dir($bin) ? $bin : '';
    }

    private function manager(): BackupManager
    {
        return new BackupManager;
    }

    /** @return array{0: array<string, string|int>, 1: array<string, string|int>} dos empresas con datos */
    private function twoCompanies(): array
    {
        Notification::fake();
        [$a, $companyA] = $this->createCompany('Empresa A');
        [$b, $companyB] = $this->createCompany('Empresa B');

        return [$this->buildScenario($a, $companyA), $this->buildScenario($b, $companyB)];
    }

    /** @return array{host: string, port: int|string, database: string, username: string, password: string} */
    private function target(): array
    {
        if (config('backup.drill_mode') === 'connection') {
            $target = $this->manager()->connection('mysql_restore');
            $pdo = $this->pdo($target);
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
            foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
                $pdo->exec("DROP TABLE `{$table}`");
            }

            return $target;
        }

        $this->server = new EphemeralMysql(new MysqlTools((string) config('backup.mysql_bin'), $this->work.'/tmp'), $this->work);

        return $this->server->start();
    }

    /** @param array{host: string, port: int|string, database: string, username: string, password: string} $c */
    private function pdo(array $c): PDO
    {
        return new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['database']};charset=utf8mb4", $c['username'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    /** @param callable(): mixed $action */
    private function assertRejected(callable $action, string $message): void
    {
        try {
            $action();
        } catch (BackupException $e) {
            $this->assertStringContainsString($message, $e->getMessage());

            return;
        }
        $this->fail("Se esperaba rechazo: {$message}");
    }

    public function test_a_full_backup_is_restored_identically_elsewhere_without_touching_the_original(): void
    {
        $this->twoCompanies();
        $manager = $this->manager();
        $original = $manager->fingerprint($manager->connection('mysql'));
        $manifest = $manager->create();
        $manager->verify($manifest['id']);

        $this->assertSame($original, $manifest['database']);
        $this->assertSame('complete', $manifest['status']);
        $this->assertSame(3, $manifest['files']['count']);
        $this->assertTrue($manager->store()->lastVerification($manifest['id'])['ok'] ?? false);

        $target = $this->target();
        $result = $manager->restoreDatabase($manifest['id'], $target);
        $this->assertSame(count($original['tables']), $result['tables']);

        // Comparación independiente del código: consultas directas en ambas bases.
        $restored = $this->pdo($target);
        foreach (['companies', 'users', 'products', 'stock_movements', 'sales', 'purchases', 'customers', 'financial_movements', 'audit_log', 'subscriptions'] as $table) {
            $expected = array_map(fn ($r) => array_map(fn ($v) => $v === null ? null : (string) $v, (array) $r), DB::table($table)->orderBy('id')->get()->all());
            $actual = array_map(fn ($r) => array_map(fn ($v) => $v === null ? null : (string) $v, $r), $restored->query("SELECT * FROM `{$table}` ORDER BY id")->fetchAll(PDO::FETCH_ASSOC));
            $this->assertNotEmpty($expected, $table);
            $this->assertSame($expected, $actual, $table);
        }
        foreach (['TABLE_CONSTRAINTS', 'STATISTICS', 'CHECK_CONSTRAINTS'] as $meta) {
            $column = $meta === 'STATISTICS' ? 'TABLE_SCHEMA' : 'CONSTRAINT_SCHEMA';
            $sql = "SELECT COUNT(*) FROM information_schema.{$meta} WHERE {$column} = DATABASE()";
            $this->assertSame((int) DB::scalar($sql), (int) $restored->query($sql)->fetchColumn(), $meta);
        }
        // Las restricciones siguen vivas: una existencia negativa se rechaza.
        try {
            $restored->exec('UPDATE stock_balances SET quantity = -1');
            $this->fail('La restricción CHECK no se restauró');
        } catch (\PDOException $e) {
            $this->assertSame(3819, $e->errorInfo[1]);
        }

        $files = $manager->restoreFiles($manifest['id'], 'files', $this->work.'/out');
        $this->assertSame(3, $files['count']);
        $this->assertSame('contenido privado', file_get_contents($this->work.'/out/storage/app/nota.txt'));
        $long = 'empresa-á/'.str_repeat('carpeta-larga-', 9).'/documento ñ.bin';
        $this->assertFileEquals($this->work.'/data/'.$long, $this->work.'/out/storage/app/'.$long);
        $manager->restoreFiles($manifest['id'], 'config', $this->work.'/out-config');
        $this->assertSame('APP_KEY=secreto-de-prueba', file_get_contents($this->work.'/out-config/.env'));

        $this->assertSame($original, $manager->fingerprint($manager->connection('mysql')), 'La base original cambió');
    }

    public function test_the_drill_recovers_everything_reconciles_and_leaves_no_traces(): void
    {
        $this->twoCompanies();
        $this->target();
        $manager = $this->manager();
        $id = $manager->create()['id'];
        $report = $manager->drill($id, true);

        $this->assertSame([2, true, true, 3, 1], [$report['companies'], $report['reconciled'], $report['original_unchanged'], $report['files'], $report['config']]);
        $this->assertSame('mysql', DB::getDefaultConnection());
        $this->assertSame([], glob($this->work.'/backups/.drill-*') ?: []);
        $this->assertSame([], array_values(array_diff(scandir($this->work.'/backups/.tmp') ?: [], ['.', '..'])), 'Quedaron archivos temporales');
    }

    public function test_the_drill_fails_if_the_restored_data_does_not_reconcile(): void
    {
        $this->twoCompanies();
        DB::table('stock_balances')->limit(1)->update(['quantity' => DB::raw('quantity + 1')]);
        $this->target();
        $manager = $this->manager();
        $id = $manager->create()['id'];
        $this->assertRejected(fn () => $manager->drill($id), 'no concilia');
        $this->assertSame('mysql', DB::getDefaultConnection());
    }

    public function test_every_kind_of_corruption_is_detected(): void
    {
        $manager = $this->manager();
        $store = $manager->store();
        $id = $manager->create()['id'];
        $dir = $store->dir($id);

        foreach (['database', 'files', 'config'] as $part) {
            $good = (string) file_get_contents("{$dir}/{$part}.enc");
            $flipped = $good;
            $flipped[(int) (strlen($good) / 2)] = chr(ord($flipped[(int) (strlen($good) / 2)]) ^ 1);
            foreach (['bit alterado' => $flipped, 'truncado' => substr($good, 0, -20), 'byte sobrante' => $good.'x', 'vacío' => ''] as $case => $bad) {
                file_put_contents("{$dir}/{$part}.enc", $bad);
                $this->assertRejected(fn () => $manager->verify($id), 'dañado');
                $this->assertFalse($store->lastVerification($id)['ok'] ?? true, $case);
            }
            // Aunque el atacante recalculara la huella del archivo, el cifrado autenticado lo detecta.
            file_put_contents("{$dir}/{$part}.enc", $flipped);
            $this->assertRejected(function () use ($dir, $part, $store, $id) {
                foreach (EncryptedReader::read("{$dir}/{$part}.enc", $store->key(), "{$id}/{$part}") as $_) {
                }
            }, 'dañado');
            file_put_contents("{$dir}/{$part}.enc", $good);
        }

        $this->assertRejected(function () use ($dir, $store, $id) { // partes intercambiadas
            foreach (EncryptedReader::read("{$dir}/files.enc", $store->key(), "{$id}/database") as $_) {
            }
        }, 'dañado');

        $manifest = (string) file_get_contents("{$dir}/manifest.json");
        file_put_contents("{$dir}/manifest.json", str_replace('complete', 'Complete', $manifest));
        $this->assertRejected(fn () => $manager->verify($id), 'alterado');
        file_put_contents("{$dir}/manifest.json", $manifest);
        $manager->verify($id);

        KeyFile::create($this->work.'/secrets/otra.key');
        config(['backup.key_file' => $this->work.'/secrets/otra.key']);
        $this->assertRejected(fn () => $this->manager()->verify($id), 'otra clave');
        $this->assertRejected(fn () => KeyFile::create($this->work.'/secrets/otra.key'), 'Nunca se sobrescribe');
    }

    public function test_backups_contain_no_plaintext(): void
    {
        $this->createCompany('Nombre Secreto SA');
        $manager = $this->manager();
        $id = $manager->create()['id'];
        $all = '';
        foreach (array_diff(scandir($manager->store()->dir($id)) ?: [], ['.', '..']) as $name) {
            $all .= file_get_contents($manager->store()->dir($id).'/'.$name);
        }
        $all .= file_get_contents($this->work.'/backups/operations.jsonl');
        foreach (['Nombre Secreto', 'secreto-de-prueba', 'contenido privado', 'argon2id', (string) config('database.connections.mysql.password')] as $secret) {
            $this->assertStringNotContainsString($secret, $all);
        }
    }

    public function test_restores_to_unsafe_or_occupied_targets_are_refused(): void
    {
        $this->twoCompanies();
        $manager = $this->manager();
        $original = $manager->fingerprint($manager->connection('mysql'));
        $id = $manager->create()['id'];

        // La base de la aplicación, por nombre…
        $this->assertRejected(fn () => $manager->restoreDatabase($id, $manager->connection('mysql'), true, BackupManager::authorizationPhrase($id, 'business_suite_test')), '_restore');

        $target = $this->target();
        // …y por identidad del servidor, aunque se llame *_restore.
        config(['database.connections.mysql_migrator' => array_merge((array) config('database.connections.mysql_migrator'), ['host' => 'localhost'], array_diff_key($target, ['host' => 0]))]);
        $this->assertRejected(fn () => $manager->restoreDatabase($id, $target), 'que usa la aplicación');
        config(['database.connections.mysql_migrator.database' => 'business_suite_test']);

        $pdo = $this->pdo($target);
        $pdo->exec('CREATE TABLE valiosa (id INT PRIMARY KEY, dato VARCHAR(20))');
        $pdo->exec("INSERT INTO valiosa VALUES (1, 'no me borres')");

        foreach ([[false, null], [true, null], [true, 'sí'], [false, BackupManager::authorizationPhrase($id, $target['database'])], [true, BackupManager::authorizationPhrase($id, 'otra_restore')]] as [$replace, $phrase]) {
            $this->assertRejected(fn () => $manager->restoreDatabase($id, $target, $replace, $phrase), 'no está vacío');
        }
        $this->assertSame('no me borres', $pdo->query('SELECT dato FROM valiosa')->fetchColumn());

        // Con autorización exacta: primero se respalda el destino y se puede recuperar.
        $result = $manager->restoreDatabase($id, $target, true, BackupManager::authorizationPhrase($id, $target['database']));
        $pre = (string) $result['pre_restore'];
        $this->assertArrayHasKey('valiosa', $manager->store()->manifest($pre)['database']['tables'] ?? []);
        $manager->restoreDatabase($pre, $target, true, BackupManager::authorizationPhrase($pre, $target['database']));
        $this->assertSame('no me borres', $this->pdo($target)->query('SELECT dato FROM valiosa')->fetchColumn());

        // Un respaldo dañado no llega a tocar el destino.
        file_put_contents($manager->store()->dir($id).'/database.enc', 'x', FILE_APPEND);
        $this->assertRejected(fn () => $manager->restoreDatabase($id, $target, true, BackupManager::authorizationPhrase($id, $target['database'])), 'dañado');
        $this->assertSame('no me borres', $this->pdo($target)->query('SELECT dato FROM valiosa')->fetchColumn());
        $this->assertSame($original, $manager->fingerprint($manager->connection('mysql')));
    }

    public function test_file_restores_never_overwrite_or_escape(): void
    {
        $manager = $this->manager();
        $id = $manager->create('files')['id'];
        $this->assertRejected(fn () => $manager->restoreFiles($id, 'files', storage_path('app')), 'independiente');
        $this->assertRejected(fn () => $manager->restoreFiles($id, 'files', $manager->store()->root.'/x'), 'independiente');
        mkdir($this->work.'/ocupada');
        file_put_contents($this->work.'/ocupada/a', '1');
        $this->assertRejected(fn () => $manager->restoreFiles($id, 'files', $this->work.'/ocupada'), 'no está vacía');

        foreach (['../fuera.txt', '/etc/x', 'C:/x', 'a\\..\\b', 'a/../../b'] as $evil) {
            $tar = '';
            Tar::write(['inocente.txt' => $this->work.'/data/nota.txt'], function (string $d) use (&$tar) {
                $tar .= $d;
            });
            $tar = substr_replace($tar, str_pad($evil, 100, "\0"), 0, 100);
            $tar = substr_replace($tar, sprintf('%06o', Tar::checksum(substr($tar, 0, 512)))."\0 ", 148, 8);
            $this->assertRejected(fn () => Tar::read([$tar], $this->work.'/destino'), 'ruta no permitida');
        }
        $this->assertFileDoesNotExist($this->work.'/fuera.txt');
    }

    public function test_failures_leave_no_partial_backup_and_are_recorded(): void
    {
        $manager = $this->manager();
        config(['database.connections.mysql_backup' => array_merge((array) config('database.connections.mysql'), ['password' => 'incorrecta'])]);
        $this->assertRejected(fn () => $manager->create('full', $manager->connection('mysql_backup')), 'No se pudo conectar');
        config(['backup.files' => ['x' => $this->work.'/no-existe']]);
        $this->assertRejected(fn () => $manager->create(), 'No existe la ruta');
        config(['backup.files' => [], 'backup.mysql_bin' => $this->work.'/sin-binarios']);
        $this->assertRejected(fn () => $manager->create(), 'mysqldump');

        $this->assertSame([], $manager->store()->ids());
        $this->assertSame([], glob($this->work.'/backups/.partial-*') ?: []);
        $this->assertSame([false, false, false], array_column($manager->store()->operations(), 'ok'));
        $this->assertStringNotContainsString('incorrecta', (string) file_get_contents($this->work.'/backups/operations.jsonl'));

        $manager->store()->locked(fn () => $this->assertRejected(fn () => $manager->create('files'), 'en curso'));
    }

    public function test_locations_inside_the_project_or_next_to_the_key_are_refused(): void
    {
        $key = $this->work.'/secrets/backup.key';
        foreach ([base_path('backups'), public_path('x'), storage_path('app/private/b')] as $path) {
            $this->assertRejected(fn () => new BackupStore($path, $key, [base_path(), public_path(), storage_path('app/private')]), 'fuera del proyecto');
        }
        $this->assertRejected(fn () => new BackupStore($this->work, $key, [base_path()]), 'junto a los respaldos');
        $this->assertRejected(fn () => Paths::normalize('relativa/x'), 'absoluta');
        $this->assertRejected(fn () => Paths::normalize($this->work.'/../x'), 'absoluta');
        config(['backup.path' => '']);
        $this->assertRejected(fn () => $this->manager()->store(), 'BACKUP_PATH');
    }

    public function test_no_web_route_exposes_backups_and_users_cannot_reach_them(): void
    {
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $this->assertDoesNotMatchRegularExpression('/backup|respald|restaur(?!ar)/i', $route->uri().' '.$route->getActionName());
        }
        // Nada en la capa web usa el gestor de respaldos.
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path())) as $file) {
            if ($file->getExtension() === 'php' && str_contains(str_replace('\\', '/', $file->getPathname()), '/Http/')) {
                $this->assertStringNotContainsString('Core\\Backup', (string) file_get_contents($file->getPathname()));
            }
        }
        [$owner, $company] = $this->createCompany();
        $id = $this->manager()->create()['id'];
        foreach (["/{$id}/database.enc", "/backups/{$id}/manifest.json", "/storage/backups/{$id}/database.enc", "/app/respaldos/{$id}", '/storage/../../backups/'.$id] as $url) {
            $this->assertContains($this->actingInCompany($owner, $company)->get($url)->getStatusCode(), [403, 404], $url);
        }
    }

    public function test_the_offsite_copy_is_verified_and_never_overwritten(): void
    {
        config(['backup.offsite_path' => $this->work.'/backups/dentro']);
        $manager = $this->manager();
        $id = $manager->create()['id'];
        $this->assertRejected(fn () => $manager->copyOffsite($id), 'distinta');

        config(['backup.offsite_path' => $this->work.'/externo']);
        $copy = $manager->copyOffsite($id);
        $this->assertFileEquals($manager->store()->dir($id).'/database.enc', $copy.'/database.enc');
        // Si la copia externa se daña, se detecta y no se sobrescribe en silencio.
        file_put_contents($copy.'/database.enc', 'dañado');
        $this->assertRejected(fn () => $manager->copyOffsite($id), 'dañado');
        $this->assertSame('dañado', file_get_contents($copy.'/database.enc'));
    }

    public function test_retention_keeps_by_period_and_never_removes_the_last_valid_backup(): void
    {
        $id = fn (string $date) => "{$date}T120000Z-full-00000000";
        $ids = array_map($id, ['20261130', '20261129', '20261128', '20261120', '20261031', '20260930', '20250101']);
        $this->assertSame([$ids[0]], Retention::keep($ids, ['last' => 0, 'daily' => 0, 'weekly' => 0, 'monthly' => 0]));
        $this->assertEqualsCanonicalizing([$ids[0], $ids[1], $ids[4], $ids[5]], Retention::keep($ids, ['last' => 1, 'daily' => 2, 'weekly' => 0, 'monthly' => 3]));

        $manager = $this->manager();
        $store = $manager->store();
        $created = [];
        for ($i = 0; $i < 4; $i++) {
            $created[] = $manager->create('files')['id'];
            usleep(1100000);
        }
        config(['backup.retention' => ['last' => 1, 'daily' => 0, 'weekly' => 0, 'monthly' => 0]]);
        $this->assertSame([], $manager->prune(), 'Sin verificar no se elimina nada');
        foreach (array_slice($created, 0, 3) as $c) {
            $manager->verify($c);
        }
        // El más nuevo no está verificado: el último VÁLIDO es el tercero y se conserva.
        $this->assertSame(0, Artisan::call('backup', ['action' => 'prune']));
        $this->assertCount(4, $store->ids(), 'Sin --force no elimina');
        $this->assertEqualsCanonicalizing([$created[0], $created[1]], $manager->prune());
        $this->assertEqualsCanonicalizing([$created[2], $created[3]], $store->ids());
    }

    public function test_monitoring_and_history_report_problems_and_tampering(): void
    {
        $manager = $this->manager();
        $this->assertContains('No hay ningún respaldo completo verificado.', $manager->problems());
        $this->assertSame(1, Artisan::call('backup', ['action' => 'check']));

        $this->assertSame(0, Artisan::call('backup', ['action' => 'run']), Artisan::output());
        $this->assertNotContains('No hay ningún respaldo completo verificado.', $manager->problems());
        $this->travel(2)->days();
        config(['backup.max_age_hours' => -1]);
        $this->assertStringContainsString('El último respaldo verificado tiene', implode(' ', $manager->problems()));

        foreach (['list', 'history'] as $action) {
            $this->assertSame(0, Artisan::call('backup', ['action' => $action]));
        }
        Artisan::call('backup', ['action' => 'show', 'id' => 'latest']);
        $this->assertStringContainsString('"type": "full"', Artisan::output());

        $log = $this->work.'/backups/operations.jsonl';
        file_put_contents($log, str_replace('"verify"', '"borrado"', (string) file_get_contents($log)));
        $this->assertSame(0, Artisan::call('backup', ['action' => 'verify', 'id' => 'latest']));
        file_put_contents($log, preg_replace('/^.*\n/', '', (string) file_get_contents($log), 1));
        $this->assertContains('El historial de operaciones fue alterado.', $manager->problems());
    }

    public function test_the_emergency_script_decrypts_without_the_application(): void
    {
        $manager = $this->manager();
        $id = $manager->create()['id'];
        $process = new Process([PHP_BINARY, '-d', 'error_reporting=0', base_path('scripts/backup/decrypt.php'), $manager->store()->dir($id), 'database', $this->work.'/secrets/backup.key'], $this->work);
        $process->mustRun();
        $this->assertSame($manager->store()->manifest($id)['parts']['database']['plain_sha256'], hash('sha256', $process->getOutput()));
    }

    public function test_the_encrypted_stream_handles_empty_and_large_contents(): void
    {
        $key = KeyFile::load($this->work.'/secrets/backup.key');
        foreach (['', 'x', random_bytes(700001), str_repeat('a', 3000000)] as $i => $content) {
            $writer = new EncryptedWriter("{$this->work}/s{$i}", $key, 'c');
            foreach (str_split($content, 99991) as $chunk) {
                $writer->write($chunk);
            }
            $writer->finish();
            $this->assertSame($content, implode('', iterator_to_array(EncryptedReader::read("{$this->work}/s{$i}", $key, 'c'), false)));
            $this->assertRejected(fn () => new EncryptedWriter("{$this->work}/s{$i}", $key, 'c'), 'ya existe');
        }
    }
}
