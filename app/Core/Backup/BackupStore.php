<?php

namespace App\Core\Backup;

/**
 * Carpeta privada de respaldos. Cada respaldo es una carpeta con sus partes
 * cifradas, un manifiesto firmado (HMAC) y su historial de verificaciones.
 * El historial vive junto a los respaldos, no en la base: si la base se
 * pierde, sigue disponible.
 *
 * @phpstan-type Part array{file: string, sha256: string, bytes: int, plain_sha256: string, plain_bytes: int}
 * @phpstan-type Manifest array{format: int, id: string, type: string, created_at: string, status: string, key_id: string, source: array<string, string>, app: array<string, mixed>, parts: array<string, Part>, database: array{structure_sha256: string, rows: int, tables: array<string, array{rows: int, sha256: string}>}|null, files: array{count: int, bytes: int, tree_sha256: string, skipped: list<string>}|null, config: array{count: int, bytes: int, tree_sha256: string, skipped: list<string>}|null}
 */
final class BackupStore
{
    public const ID = '/^\d{8}T\d{6}Z-(full|database|files|prerestore)-[0-9a-f]{8}$/';

    /** @param list<string> $forbidden carpetas donde no puede haber respaldos */
    public function __construct(public readonly string $root, private readonly string $keyFile, array $forbidden)
    {
        foreach ($forbidden as $path) {
            if (Paths::isInside($root, $path) || Paths::isInside($keyFile, $path)) {
                throw new BackupException('Los respaldos y su clave deben estar fuera del proyecto y de cualquier carpeta publicada.');
            }
        }

        if (Paths::isInside($keyFile, $root)) {
            throw new BackupException('La clave no puede guardarse junto a los respaldos.');
        }

        if (! is_dir($root) && ! @mkdir($root, 0700, true)) {
            throw new BackupException("No se pudo crear la carpeta de respaldos: {$root}");
        }
    }

    public function key(): string
    {
        return KeyFile::load($this->keyFile);
    }

    public function dir(string $id): string
    {
        if (preg_match(self::ID, $id) !== 1) {
            throw new BackupException("Identificador de respaldo no válido: {$id}");
        }

        return $this->root.'/'.$id;
    }

    /** @return list<string> del más reciente al más antiguo */
    public function ids(): array
    {
        $ids = array_values(array_filter(scandir($this->root) ?: [], fn (string $n) => preg_match(self::ID, $n) === 1 && is_dir($this->root.'/'.$n)));
        rsort($ids);

        return $ids;
    }

    /** @param Manifest $manifest */
    public function writeManifest(string $dir, array $manifest): void
    {
        $json = (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        foreach (['manifest.json' => $json, 'manifest.sig' => hash_hmac('sha256', $json, $this->signingKey())] as $name => $content) {
            $handle = @fopen("{$dir}/{$name}", 'xb');
            if ($handle === false || fwrite($handle, $content) !== strlen($content) || ! fclose($handle)) {
                throw new BackupException('No se pudo escribir el manifiesto.');
            }
            chmod("{$dir}/{$name}", 0600);
        }
    }

    /** @return Manifest manifiesto con la firma comprobada */
    public function manifest(string $id): array
    {
        $dir = $this->dir($id);
        $json = is_file("{$dir}/manifest.json") ? (string) file_get_contents("{$dir}/manifest.json") : '';
        $signature = is_file("{$dir}/manifest.sig") ? trim((string) file_get_contents("{$dir}/manifest.sig")) : '';

        if ($json === '' || ! hash_equals(hash_hmac('sha256', $json, $this->signingKey()), $signature)) {
            throw new BackupException("El manifiesto de {$id} falta, fue alterado o corresponde a otra clave.");
        }

        /** @var Manifest $manifest */
        $manifest = json_decode($json, true, 64, JSON_THROW_ON_ERROR);

        if ($manifest['id'] !== $id || $manifest['format'] !== 1) {
            throw new BackupException("El manifiesto de {$id} no corresponde a este respaldo.");
        }

        return $manifest;
    }

    /** @return array{at: string, ok: bool, detail: string}|null */
    public function lastVerification(string $id): ?array
    {
        $file = $this->dir($id).'/verifications.jsonl';
        $lines = is_file($file) ? array_filter(explode("\n", (string) file_get_contents($file))) : [];
        /** @var array{at: string, ok: bool, detail: string}|null */
        $last = $lines === [] ? null : json_decode((string) end($lines), true);

        return $last;
    }

    public function recordVerification(string $id, bool $ok, string $detail): void
    {
        $line = (string) json_encode(['at' => gmdate('c'), 'ok' => $ok, 'detail' => $detail], JSON_UNESCAPED_UNICODE);
        file_put_contents($this->dir($id).'/verifications.jsonl', $line."\n", FILE_APPEND | LOCK_EX);
    }

    /**
     * Historial de operaciones, encadenado por hash: borrar o editar una línea se nota.
     *
     * @param  array<string, mixed>  $data
     */
    public function log(string $operation, bool $ok, array $data = []): void
    {
        $file = $this->root.'/operations.jsonl';
        $handle = fopen($file, 'c+b');

        if ($handle === false || ! flock($handle, LOCK_EX)) {
            throw new BackupException('No se pudo registrar la operación.');
        }

        $lines = array_filter(explode("\n", (string) stream_get_contents($handle)));
        $entry = ['at' => gmdate('c'), 'operation' => $operation, 'ok' => $ok, 'user' => get_current_user(), 'host' => (string) gethostname()]
            + $data + ['prev' => $lines === [] ? str_repeat('0', 64) : hash('sha256', (string) end($lines))];
        fseek($handle, 0, SEEK_END);
        fwrite($handle, json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
        fclose($handle);
        chmod($file, 0600);
    }

    /** @return list<array<string, mixed>> */
    public function operations(): array
    {
        $file = $this->root.'/operations.jsonl';
        $previous = str_repeat('0', 64);
        $entries = [];

        foreach (is_file($file) ? array_filter(explode("\n", (string) file_get_contents($file))) : [] as $line) {
            /** @var array<string, mixed> $entry */
            $entry = (array) json_decode($line, true);
            $entry['intact'] = ($entry['prev'] ?? null) === $previous;
            $previous = hash('sha256', $line);
            $entries[] = $entry;
        }

        return $entries;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function locked(callable $callback): mixed
    {
        $handle = fopen($this->root.'/.lock', 'c');

        if ($handle === false || ! flock($handle, LOCK_EX | LOCK_NB)) {
            throw new BackupException('Ya hay una operación de respaldo en curso.');
        }

        try {
            return $callback();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private function signingKey(): string
    {
        return hash_hmac('sha256', 'business-suite-backup-manifest', $this->key(), true);
    }
}
