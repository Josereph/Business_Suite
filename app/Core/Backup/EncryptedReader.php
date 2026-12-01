<?php

namespace App\Core\Backup;

use Generator;

/**
 * Lee lo que escribió EncryptedWriter. Cualquier alteración, truncamiento,
 * byte sobrante o clave incorrecta lanza BackupException. Sin dependencias de
 * Laravel: scripts/backup/decrypt.php lo usa en una emergencia.
 */
final class EncryptedReader
{
    /** @return Generator<int, string> contenido en claro por bloques */
    public static function read(string $path, #[\SensitiveParameter] string $key, string $context): Generator
    {
        $handle = is_file($path) ? fopen($path, 'rb') : false;

        if ($handle === false) {
            throw new BackupException("Falta el archivo {$path}.");
        }

        try {
            $header = fread($handle, strlen(EncryptedWriter::MAGIC) + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);

            if (! is_string($header) || ! str_starts_with($header, EncryptedWriter::MAGIC) || strlen($header) !== 30) {
                throw new BackupException('El archivo no es un respaldo válido.');
            }

            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull(substr($header, 6), $key);
            $gzip = inflate_init(ZLIB_ENCODING_GZIP);

            if ($gzip === false) {
                throw new BackupException('No se pudo iniciar la descompresión.');
            }

            do {
                $size = self::exact($handle, 4);
                $length = unpack('N', $size)[1] ?? 0;

                if ($length < SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES || $length > 1048576) {
                    throw new BackupException('Respaldo dañado: trama de tamaño inválido.');
                }

                $result = sodium_crypto_secretstream_xchacha20poly1305_pull($state, self::exact($handle, $length), $context);

                if (! is_array($result)) {
                    throw new BackupException('Respaldo dañado, alterado o cifrado con otra clave.');
                }

                $plain = @inflate_add($gzip, $result[0]);

                if ($plain === false) {
                    throw new BackupException('Respaldo dañado: compresión inválida.');
                }

                if ($plain !== '') {
                    yield $plain;
                }

                $final = $result[1] === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
            } while (! $final);

            if (inflate_get_status($gzip) !== ZLIB_STREAM_END || fgetc($handle) !== false) {
                throw new BackupException('Respaldo dañado: contenido incompleto o sobrante.');
            }
        } finally {
            fclose($handle);
        }
    }

    /** @param resource $handle */
    private static function exact($handle, int $length): string
    {
        $data = '';

        while (strlen($data) < $length) {
            $part = fread($handle, $length - strlen($data));

            if ($part === false || $part === '') {
                throw new BackupException('Respaldo incompleto: el archivo está truncado.');
            }

            $data .= $part;
        }

        return $data;
    }
}
