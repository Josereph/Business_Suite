<?php

namespace App\Core\Backup;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class Paths
{
    /** Ruta absoluta normalizada, resolviendo enlaces de la parte que ya existe. */
    public static function normalize(string $path): string
    {
        $absolute = preg_match('#^([A-Za-z]:[\\\\/]|/|\\\\\\\\)#', $path) === 1;

        if (! $absolute || in_array('..', preg_split('#[\\\\/]#', $path) ?: [], true)) {
            throw new BackupException("La ruta debe ser absoluta y sin '..': {$path}");
        }

        $rest = '';
        $current = rtrim($path, '/\\');

        while (! file_exists($current) && dirname($current) !== $current) {
            $rest = '/'.basename($current).$rest;
            $current = dirname($current);
        }

        $normalized = rtrim(str_replace('\\', '/', (string) realpath($current)), '/').$rest;

        return DIRECTORY_SEPARATOR === '\\' ? mb_strtolower($normalized) : $normalized;
    }

    public static function isInside(string $path, string $parent): bool
    {
        $parent = self::normalize($parent);

        return self::normalize($path) === $parent || str_starts_with(self::normalize($path).'/', $parent.'/');
    }

    public static function deleteTree(string $dir): void
    {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            // Un enlace se elimina como enlace: nunca se sigue.
            $file->isDir() && ! $file->isLink() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
        }

        @rmdir($dir);
    }

    public static function directorySize(string $dir): int
    {
        $total = 0;
        /** @var SplFileInfo $file */
        foreach (new FilesystemIterator($dir) as $file) {
            $total += $file->isFile() ? $file->getSize() : 0;
        }

        return $total;
    }
}
