<?php

namespace App\Core\Backup;

use PDO;
use PDOException;

/**
 * Instancia MySQL temporal, con su propio directorio de datos, puerto y
 * contraseña aleatoria, solo en 127.0.0.1. Sirve para restaurar y comprobar
 * un respaldo sin poder tocar la base original. Se elimina al terminar.
 */
final class EphemeralMysql
{
    private const MARKER = '.bs-ephemeral';

    /** @var resource|null */
    private $process;

    private readonly string $dir;

    private readonly int $port;

    private readonly string $password;

    public function __construct(private readonly MysqlTools $tools, string $parent)
    {
        $this->dir = rtrim($parent, '/\\').DIRECTORY_SEPARATOR.'ephemeral-'.bin2hex(random_bytes(6));
        $this->password = bin2hex(random_bytes(24));
        $socket = stream_socket_server('tcp://127.0.0.1:0');

        if ($socket === false || ! mkdir($this->dir, 0700, true)) {
            throw new BackupException('No se pudo preparar la instancia temporal.');
        }

        $this->port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        touch($this->dir.'/'.self::MARKER);
    }

    /** @return array{host: string, port: int, database: string, username: string, password: string} */
    public function start(): array
    {
        $mysqld = $this->tools->binary('mysqld');
        $data = $this->dir.DIRECTORY_SEPARATOR.'data';
        $log = $this->dir.DIRECTORY_SEPARATOR.'mysqld.log';
        $common = ['--no-defaults', "--datadir={$data}", "--log-error={$log}"];
        $init = proc_open([$mysqld, ...$common, '--initialize-insecure'], [['file', $this->null(), 'r'], ['file', $this->null(), 'w'], ['file', $this->null(), 'w']], $pipes, null, null, ['bypass_shell' => true]);

        if (! is_resource($init) || proc_close($init) !== 0) {
            throw new BackupException('No se pudo iniciar la instancia temporal: '.$this->tail($log));
        }

        $sql = $this->dir.DIRECTORY_SEPARATOR.'init.sql';
        file_put_contents($sql, "ALTER USER 'root'@'localhost' IDENTIFIED BY '{$this->password}';\nCREATE DATABASE business_suite_restore CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;\n");
        chmod($sql, 0600);
        $process = proc_open([$mysqld, ...$common, "--port={$this->port}", '--bind-address=127.0.0.1', '--mysqlx=OFF', '--skip-log-bin', '--default-time-zone=+00:00',
            '--socket='.$this->dir.'/s.sock', '--pid-file='.$this->dir.'/mysqld.pid', "--init-file={$sql}"],
            [['file', $this->null(), 'r'], ['file', $this->null(), 'w'], ['file', $this->null(), 'w']], $pipes, null, null, ['bypass_shell' => true]);

        if (! is_resource($process)) {
            throw new BackupException('No se pudo arrancar la instancia temporal.');
        }
        $this->process = $process;

        $connection = ['host' => '127.0.0.1', 'port' => $this->port, 'database' => 'business_suite_restore', 'username' => 'root', 'password' => $this->password];
        $deadline = microtime(true) + 60;

        while (true) {
            try {
                new PDO("mysql:host=127.0.0.1;port={$this->port};dbname=business_suite_restore", 'root', $this->password);
                unlink($sql);

                return $connection;
            } catch (PDOException $e) {
                if (microtime(true) > $deadline || ! proc_get_status($process)['running']) {
                    throw new BackupException('La instancia temporal no respondió: '.$this->tail($log), 0, $e);
                }
                usleep(250000);
            }
        }
    }

    public function destroy(): void
    {
        if (is_resource($this->process)) {
            try {
                (new PDO("mysql:host=127.0.0.1;port={$this->port}", 'root', $this->password))->exec('SHUTDOWN');
            } catch (PDOException) {
                proc_terminate($this->process);
            }
            proc_close($this->process); // espera a que termine y suelte los archivos
            $this->process = null;
        }

        if (is_file($this->dir.'/'.self::MARKER)) {
            Paths::deleteTree($this->dir);
        }
    }

    private function null(): string
    {
        return DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
    }

    private function tail(string $log): string
    {
        return is_file($log) ? mb_substr(trim((string) file_get_contents($log)), -300) : 'sin registro (revisa BACKUP_MYSQL_BIN)';
    }
}
