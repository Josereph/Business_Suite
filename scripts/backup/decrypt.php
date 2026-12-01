<?php

/*
 * Emergencia: descifra una parte de un respaldo SIN la aplicación ni Composer.
 * Solo necesita PHP con sodium y zlib.
 *
 *   php scripts/backup/decrypt.php <carpeta-del-respaldo> <database|files|config> <archivo-clave> > salida
 *
 * "database" produce SQL; "files" y "config", un tar estándar. La salida queda
 * SIN cifrar: redirígela a un lugar privado y elimínala al terminar.
 */

use App\Core\Backup\EncryptedReader;
use App\Core\Backup\KeyFile;

$core = __DIR__.'/../../app/Core/Backup/';
foreach (['BackupException', 'EncryptedWriter', 'EncryptedReader', 'KeyFile'] as $class) {
    require_once $core.$class.'.php';
}

if ($argc !== 4 || ! in_array($argv[2], ['database', 'files', 'config'], true)) {
    fwrite(STDERR, "Uso: php decrypt.php <carpeta-del-respaldo> <database|files|config> <archivo-clave> > salida\n");
    exit(2);
}

try {
    $id = basename((string) realpath($argv[1]));
    foreach (EncryptedReader::read("{$argv[1]}/{$argv[2]}.enc", KeyFile::load($argv[3]), "{$id}/{$argv[2]}") as $chunk) {
        fwrite(STDOUT, $chunk);
    }
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage()."\n");
    exit(1);
}
