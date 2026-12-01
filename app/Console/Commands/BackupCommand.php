<?php

namespace App\Console\Commands;

use App\Core\Backup\BackupException;
use App\Core\Backup\BackupManager;
use App\Core\Backup\BackupStore;
use App\Core\Backup\KeyFile;
use App\Core\Backup\Paths;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Respaldos y recuperación. Manual: docs/operacion/respaldos.md y restauracion.md. */
class BackupCommand extends Command
{
    protected $signature = 'backup
        {action : key, run, list, show, verify, files, database, drill, offsite, prune, check o history}
        {id? : identificador del respaldo, o "latest"}
        {--type=full : run: full, database o files}
        {--offsite : run: copiar también a la segunda ubicación}
        {--part=files : files: files o config}
        {--to= : files: carpeta nueva de destino}
        {--replace : database: permite un destino con tablas (exige autorización)}
        {--authorize= : database: frase exacta de autorización}
        {--compare-original : drill: comprueba que la base original no cambió}
        {--force : prune: elimina de verdad (sin esto solo muestra)}';

    protected $description = 'Crea, verifica, restaura y vigila los respaldos';

    public function handle(BackupManager $manager): int
    {
        try {
            return match ((string) $this->argument('action')) {
                'key' => $this->key(),
                'run' => $this->backup($manager),
                'list' => $this->listAll($manager),
                'show' => $this->show($manager),
                'verify' => $this->verify($manager),
                'database' => $this->database($manager),
                'files' => $this->files($manager),
                'drill' => $this->drill($manager),
                'offsite' => $this->offsite($manager),
                'prune' => $this->prune($manager),
                'check' => $this->check($manager),
                'history' => $this->history($manager),
                default => throw new BackupException('Acción desconocida. Usa: php artisan help backup'),
            };
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            if (in_array($this->argument('action'), ['run', 'check', 'drill', 'offsite'], true)) {
                $this->alert2('Falló "backup '.$this->argument('action').'": '.$e->getMessage());
            }

            return self::FAILURE;
        }
    }

    private function key(): int
    {
        $path = (string) config('backup.key_file');

        if ($path === '' || Paths::isInside($path, base_path())) {
            throw new BackupException('Define BACKUP_KEY_FILE fuera del proyecto.');
        }

        KeyFile::create($path);
        $this->info('Clave creada: '.$path.' (id '.KeyFile::id(KeyFile::load($path)).')');
        $this->warn('Guarda una copia en otro lugar seguro: sin la clave, los respaldos NO se pueden recuperar.');

        return self::SUCCESS;
    }

    private function backup(BackupManager $manager): int
    {
        $type = (string) $this->option('type');

        if (! in_array($type, ['full', 'database', 'files'], true)) {
            throw new BackupException('Tipo no válido: full, database o files.');
        }

        $manifest = $manager->create($type);
        $manager->verify($manifest['id']);
        $this->info("Respaldo creado y verificado: {$manifest['id']}");
        $this->line('Ubicación: '.$manager->store()->dir($manifest['id']));

        if ($this->option('offsite')) {
            $this->info('Segunda copia verificada: '.$manager->copyOffsite($manifest['id']));
        }

        return self::SUCCESS;
    }

    private function listAll(BackupManager $manager): int
    {
        $store = $manager->store();
        $rows = [];

        foreach ($store->ids() as $id) {
            try {
                $manifest = $store->manifest($id);
                $verified = $store->lastVerification($id);
                $rows[] = [$id, $manifest['created_at'], $manifest['type'], $this->size(Paths::directorySize($store->dir($id))), $manifest['status'],
                    $verified === null ? 'sin verificar' : ($verified['ok'] ? 'correcto' : 'DAÑADO').' '.$verified['at']];
            } catch (BackupException) {
                $rows[] = [$id, '?', '?', '?', 'INVÁLIDO', 'manifiesto alterado o clave distinta'];
            }
        }

        $this->table(['Identificador', 'Fecha (UTC)', 'Tipo', 'Tamaño', 'Estado', 'Verificación'], $rows);
        $this->line('Ubicación: '.$store->root);

        return self::SUCCESS;
    }

    private function show(BackupManager $manager): int
    {
        $this->line((string) json_encode($manager->store()->manifest($this->id($manager)), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }

    private function verify(BackupManager $manager): int
    {
        $manifest = $manager->verify($this->id($manager));
        $this->info("Correcto: {$manifest['id']} (".($manifest['database']['rows'] ?? 0).' filas, '.($manifest['files']['count'] ?? 0).' archivos)');

        return self::SUCCESS;
    }

    private function database(BackupManager $manager): int
    {
        $id = $this->id($manager);
        $target = $manager->connection((string) config('backup.restore_connection'));
        $this->warn("Destino: {$target['host']}:{$target['port']}/{$target['database']}");

        if ($this->option('replace') && $this->option('authorize') === null) {
            throw new BackupException('Para reemplazar un destino con datos agrega: --authorize="'.BackupManager::authorizationPhrase($id, $target['database']).'"');
        }

        $result = $manager->restoreDatabase($id, $target, (bool) $this->option('replace'), $this->option('authorize'));
        $this->info("Base restaurada e idéntica al respaldo: {$result['tables']} tablas, {$result['rows']} filas.");

        if ($result['pre_restore'] !== null) {
            $this->info("El contenido anterior del destino quedó en {$result['pre_restore']}.");
        }

        return self::SUCCESS;
    }

    private function files(BackupManager $manager): int
    {
        $to = (string) $this->option('to');
        $part = (string) $this->option('part');

        if ($to === '' || ! in_array($part, ['files', 'config'], true)) {
            throw new BackupException('Indica --to=<carpeta nueva> y --part=files o config.');
        }

        $result = $manager->restoreFiles($this->id($manager), $part, $to);
        $this->info("{$result['count']} archivo(s) restaurados y comprobados en {$to}");

        return self::SUCCESS;
    }

    private function drill(BackupManager $manager): int
    {
        $report = $manager->drill($this->id($manager), (bool) $this->option('compare-original'));
        $this->info('Simulacro de recuperación correcto.');

        foreach ($report as $key => $value) {
            $this->line(str_pad($key, 20).(is_bool($value) ? ($value ? 'sí' : 'no') : (string) ($value ?? 'no comparado')));
        }

        return self::SUCCESS;
    }

    private function offsite(BackupManager $manager): int
    {
        $this->info('Segunda copia verificada: '.$manager->copyOffsite($this->id($manager)));

        return self::SUCCESS;
    }

    private function prune(BackupManager $manager): int
    {
        $expired = $this->option('force') ? $manager->prune() : array_column($manager->expired(), 'id');
        $this->info(($this->option('force') ? 'Eliminados: ' : 'Se eliminarían (usa --force): ').count($expired));
        array_walk($expired, fn (string $id) => $this->line($id));

        return self::SUCCESS;
    }

    private function check(BackupManager $manager): int
    {
        $problems = $manager->problems();

        if ($problems === []) {
            $this->info('Respaldos en orden.');

            return self::SUCCESS;
        }

        array_walk($problems, fn (string $p) => $this->error($p));
        $this->alert2(implode("\n", $problems));

        return self::FAILURE;
    }

    private function history(BackupManager $manager): int
    {
        $this->table(['Fecha (UTC)', 'Operación', 'Resultado', 'Respaldo', 'Usuario', 'Registro'], array_map(fn (array $o) => [
            $o['at'], $o['operation'], $o['ok'] ? 'correcto' : 'FALLÓ: '.mb_substr((string) ($o['error'] ?? ''), 0, 60), $o['id'] ?? '', $o['user'], $o['intact'] ? 'íntegro' : 'ALTERADO',
        ], array_slice($manager->store()->operations(), -50)));

        return self::SUCCESS;
    }

    private function id(BackupManager $manager): string
    {
        $id = (string) $this->argument('id');

        if ($id === 'latest') {
            foreach ($manager->store()->ids() as $candidate) {
                if (str_contains($candidate, '-full-')) {
                    return $candidate;
                }
            }
        }

        if (preg_match(BackupStore::ID, $id) !== 1) {
            throw new BackupException('Indica el identificador del respaldo (php artisan backup list) o "latest".');
        }

        return $id;
    }

    private function alert2(string $message): void
    {
        Log::critical('[respaldos] '.$message);

        if (is_string($email = config('backup.alert_email')) && $email !== '') {
            try {
                Mail::raw($message, fn ($mail) => $mail->to($email)->subject('Alerta de respaldos — '.config('app.name')));
            } catch (Throwable $e) {
                Log::critical('[respaldos] No se pudo enviar el aviso: '.$e->getMessage());
            }
        }
    }

    private function size(int $bytes): string
    {
        return $bytes >= 1048576 ? round($bytes / 1048576, 1).' MB' : round($bytes / 1024, 1).' kB';
    }
}
