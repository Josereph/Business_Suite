<?php

namespace App\Core\Backup;

use HashContext;

/**
 * Huella de un volcado determinista (una fila por línea, ordenado por clave
 * primaria, sin comentarios ni fechas): filas y SHA-256 por tabla, y SHA-256
 * de la estructura. Dos bases con la misma huella tienen los mismos datos.
 */
final class DumpInspector
{
    private string $pending = '';

    /** @var array<string, array{rows: int, hash: HashContext}> */
    private array $tables = [];

    private HashContext $structure;

    public function __construct()
    {
        $this->structure = hash_init('sha256');
    }

    public function feed(string $data): void
    {
        $lines = explode("\n", $this->pending.$data);
        $this->pending = (string) array_pop($lines);

        foreach ($lines as $line) {
            $this->line($line);
        }
    }

    /** @return array{structure_sha256: string, rows: int, tables: array<string, array{rows: int, sha256: string}>} */
    public function result(): array
    {
        if ($this->pending !== '') {
            $this->line($this->pending);
            $this->pending = '';
        }

        ksort($this->tables);
        $tables = array_map(fn (array $t) => ['rows' => $t['rows'], 'sha256' => hash_final($t['hash'])], $this->tables);

        return ['structure_sha256' => hash_final($this->structure), 'rows' => array_sum(array_column($tables, 'rows')), 'tables' => $tables];
    }

    private function line(string $line): void
    {
        $line = rtrim($line, "\r");

        if (preg_match('/^INSERT INTO `([^`]+)` VALUES /', $line, $m)) {
            $this->tables[$m[1]] ??= ['rows' => 0, 'hash' => hash_init('sha256')];
            $this->tables[$m[1]]['rows']++;
            hash_update($this->tables[$m[1]]['hash'], $line."\n");

            return;
        }

        if (preg_match('/^CREATE TABLE `([^`]+)`/', $line, $m)) {
            $this->tables[$m[1]] ??= ['rows' => 0, 'hash' => hash_init('sha256')];
        }

        hash_update($this->structure, $line."\n");
    }
}
