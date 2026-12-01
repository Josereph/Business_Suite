<?php

namespace App\Core\Backup;

/** Clave de cifrado: 32 bytes en base64, en un archivo separado de los respaldos. */
final class KeyFile
{
    public static function create(string $path): void
    {
        $handle = @fopen($path, 'xb');

        if ($handle === false) {
            throw new BackupException("No se creó la clave: {$path} ya existe o no se puede escribir. Nunca se sobrescribe.");
        }

        chmod($path, 0600);
        fwrite($handle, base64_encode(sodium_crypto_secretstream_xchacha20poly1305_keygen())."\n");
        fclose($handle);
    }

    public static function load(string $path): string
    {
        $raw = is_file($path) ? file_get_contents($path) : false;
        $key = is_string($raw) ? base64_decode(trim($raw), true) : false;

        if (! is_string($key) || strlen($key) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
            throw new BackupException('La clave de respaldos no existe o no es válida.');
        }

        if (DIRECTORY_SEPARATOR === '/' && (fileperms($path) & 0077) !== 0) {
            throw new BackupException('La clave de respaldos es legible por otros usuarios: chmod 600.');
        }

        return $key;
    }

    /** Identificador público de la clave (no permite deducirla). */
    public static function id(#[\SensitiveParameter] string $key): string
    {
        return substr(hash_hmac('sha256', 'business-suite-backup-key-id', $key), 0, 16);
    }
}
