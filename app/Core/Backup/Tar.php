<?php

namespace App\Core\Backup;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Archivo tar estándar en flujo (ustar + nombres largos de GNU): se puede
 * abrir con cualquier herramienta después de descifrarlo. Al extraer se
 * rechazan rutas que escapen del destino y todo lo que no sea un archivo.
 */
final class Tar
{
    /**
     * @param  array<string, string>  $sources  nombre en el archivo => ruta (archivo o carpeta)
     * @param  callable(string): void  $write
     * @return array{count: int, bytes: int, tree_sha256: string, skipped: list<string>}
     */
    public static function write(array $sources, callable $write): array
    {
        $files = [];
        $skipped = [];

        foreach ($sources as $name => $path) {
            if (is_file($path)) {
                $files[$name] = $path;
            } elseif (is_dir($path)) {
                $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
                /** @var SplFileInfo $file */
                foreach ($iterator as $file) {
                    $relative = $name.'/'.str_replace('\\', '/', substr($file->getPathname(), strlen($path) + 1));
                    $file->isLink() || ! $file->isFile() ? $skipped[] = $relative : $files[$relative] = $file->getPathname();
                }
            } else {
                throw new BackupException("No existe la ruta a respaldar: {$path}");
            }
        }

        ksort($files, SORT_STRING);
        $tree = [];
        $total = 0;

        foreach ($files as $name => $path) {
            $name = (string) $name;
            $handle = fopen($path, 'rb');

            if ($handle === false) {
                throw new BackupException("No se pudo leer {$path}");
            }

            $stat = (array) fstat($handle);
            $size = (int) ($stat['size'] ?? 0);

            if (strlen($name) > 100) {
                $long = $name."\0";
                $write(self::header('././@LongLink', strlen($long), 0, 'L').$long.self::padding(strlen($long)));
            }

            $write(self::header(substr($name, 0, 100), $size, (int) ($stat['mtime'] ?? 0), '0'));
            $hash = hash_init('sha256');
            $read = 0;

            while (! feof($handle) && $read <= $size) {
                $chunk = (string) fread($handle, 65536);
                $read += strlen($chunk);
                hash_update($hash, $chunk);
                if ($chunk !== '') {
                    $write($chunk);
                }
            }
            fclose($handle);

            if ($read !== $size) {
                throw new BackupException("El archivo cambió mientras se respaldaba: {$name}. Reintenta.");
            }

            $write(self::padding($size));
            $tree[$name] = [$size, hash_final($hash)];
            $total += $size;
        }

        $write(str_repeat("\0", 1024));

        return ['count' => count($tree), 'bytes' => $total, 'tree_sha256' => self::treeHash($tree), 'skipped' => $skipped];
    }

    /**
     * Extrae (o solo comprueba, con $destination null) y devuelve la huella.
     *
     * @param  iterable<string>  $chunks
     * @return array{count: int, bytes: int, tree_sha256: string}
     */
    public static function read(iterable $chunks, ?string $destination): array
    {
        $reader = new TarReader($destination);

        foreach ($chunks as $chunk) {
            $reader->feed($chunk);
        }

        $tree = $reader->finish();

        return ['count' => count($tree), 'bytes' => array_sum(array_column($tree, 0)), 'tree_sha256' => self::treeHash($tree)];
    }

    /** @param array<string, array{int, string}> $tree */
    private static function treeHash(array $tree): string
    {
        ksort($tree, SORT_STRING);
        $context = hash_init('sha256');

        foreach ($tree as $name => [$size, $sha]) {
            hash_update($context, "{$name}\0{$size}\0{$sha}\n");
        }

        return hash_final($context);
    }

    private static function header(string $name, int $size, int $mtime, string $type): string
    {
        $block = str_pad($name, 100, "\0")."0000600\0"."0000000\0"."0000000\0"
            .sprintf('%011o', $size)."\0".sprintf('%011o', $mtime)."\0".'        '.$type
            .str_repeat("\0", 100)."ustar\0".'00'.str_repeat("\0", 247);

        return substr_replace($block, sprintf('%06o', self::checksum($block))."\0 ", 148, 8);
    }

    public static function checksum(string $block): int
    {
        return (int) array_sum((array) unpack('C*', substr_replace($block, '        ', 148, 8)));
    }

    private static function padding(int $size): string
    {
        return str_repeat("\0", (512 - $size % 512) % 512);
    }
}
