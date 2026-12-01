<?php

namespace App\Core\Backup;

/**
 * mysqldump y mysql por tuberías directas (sin shell y sin volcado en disco).
 * La contraseña va en un archivo de opciones temporal y privado, nunca en la
 * línea de comandos, y se borra siempre.
 *
 * @phpstan-type Connection array{host: string, port: int|string, database: string, username: string, password: string}
 */
final class MysqlTools
{
    public function __construct(private readonly string $bin, private readonly string $tempDir) {}

    /**
     * @param  Connection  $connection
     * @param  callable(string): void  $onData
     */
    public function dump(array $connection, callable $onData): void
    {
        // Sin DROP TABLE: importar sobre una base con tablas falla en vez de destruirlas.
        $options = ['--single-transaction', '--no-tablespaces', '--set-gtid-purged=OFF', '--skip-add-drop-table', '--skip-add-locks',
            '--skip-lock-tables', '--no-autocommit', '--triggers', '--routines', '--events', '--hex-blob', '--skip-comments', '--skip-dump-date',
            '--order-by-primary', '--skip-extended-insert', '--default-character-set=utf8mb4'];

        $this->run('mysqldump', $connection, $options, function ($stdin, $stdout) use ($onData): void {
            fclose($stdin);
            while (! feof($stdout)) {
                $data = fread($stdout, 65536);
                if ($data !== false && $data !== '') {
                    $onData($data);
                }
            }
        });
    }

    /**
     * @param  Connection  $connection
     * @param  iterable<string>  $chunks
     */
    public function import(array $connection, iterable $chunks): void
    {
        $this->run('mysql', $connection, ['--default-character-set=utf8mb4', '--batch', '--skip-reconnect'], function ($stdin) use ($chunks): void {
            foreach ($chunks as $chunk) {
                for ($offset = 0; $offset < strlen($chunk); $offset += $written) {
                    $written = @fwrite($stdin, substr($chunk, $offset));
                    if ($written === false || $written === 0) {
                        return; // mysql terminó: el código de salida y stderr explican por qué
                    }
                }
            }
            fclose($stdin);
        });
    }

    public function binary(string $name): string
    {
        $file = $name.(DIRECTORY_SEPARATOR === '\\' ? '.exe' : '');

        return $this->bin === '' ? $file : rtrim($this->bin, '/\\').DIRECTORY_SEPARATOR.$file;
    }

    /**
     * @param  Connection  $connection
     * @param  list<string>  $options
     * @param  callable(resource, resource): void  $io
     */
    private function run(string $program, array $connection, array $options, callable $io): void
    {
        $optionFile = $this->temp();
        $errorFile = $this->temp();

        try {
            $password = addcslashes($connection['password'], '\\"');
            file_put_contents($optionFile, "[client]\npassword=\"{$password}\"\n");
            $command = [$this->binary($program), "--defaults-file={$optionFile}", '--protocol=TCP', "--host={$connection['host']}",
                "--port={$connection['port']}", "--user={$connection['username']}", ...$options, $connection['database']];
            $process = @proc_open($command, [['pipe', 'r'], ['pipe', 'w'], ['file', $errorFile, 'a']], $pipes, null, null, ['bypass_shell' => true]);

            if (! is_resource($process)) {
                throw new BackupException("No se pudo ejecutar {$program}. Revisa BACKUP_MYSQL_BIN.");
            }

            try {
                $io($pipes[0], $pipes[1]);
            } catch (\Throwable $e) {
                proc_terminate($process);
                throw $e;
            } finally {
                foreach ($pipes as $pipe) {
                    if (is_resource($pipe)) {
                        fclose($pipe);
                    }
                }
                $code = proc_close($process);
            }

            if ($code !== 0) {
                $message = trim((string) preg_replace('/^.*\[Warning\].*$/mi', '', (string) file_get_contents($errorFile)));
                throw new BackupException("{$program} terminó con error {$code}: ".mb_substr($message, 0, 400));
            }
        } finally {
            @unlink($optionFile);
            @unlink($errorFile);
        }
    }

    private function temp(): string
    {
        if (! is_dir($this->tempDir) && ! mkdir($this->tempDir, 0700, true)) {
            throw new BackupException('No se pudo crear la carpeta temporal privada.');
        }

        $path = tempnam($this->tempDir, 'bsk');

        if ($path === false || ! str_starts_with((string) realpath($path), (string) realpath($this->tempDir))) {
            throw new BackupException('No se pudo crear un archivo temporal privado.');
        }

        chmod($path, 0600);

        return $path;
    }
}
