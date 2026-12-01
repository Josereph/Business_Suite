<?php

namespace App\Core\Backup;

use DeflateContext;
use HashContext;

/**
 * Escribe un flujo comprimido (gzip) y cifrado (XChaCha20-Poly1305,
 * secretstream de libsodium). El contenido en claro nunca toca el disco.
 *
 * Formato: "BSBK1\n" + cabecera (24 bytes) + tramas [uint32 BE][cifrado]. La
 * última trama lleva la etiqueta FINAL: un archivo truncado se detecta. Cada
 * trama se liga a $context (respaldo y parte): no se pueden intercambiar.
 */
final class EncryptedWriter
{
    public const MAGIC = "BSBK1\n";

    private const CHUNK = 65536;

    /** @var resource */
    private $handle;

    private string $state;

    private string $buffer = '';

    private DeflateContext $gzip;

    private HashContext $plainHash;

    private HashContext $cipherHash;

    private int $plainBytes = 0;

    public function __construct(string $path, #[\SensitiveParameter] string $key, private readonly string $context)
    {
        $handle = @fopen($path, 'xb'); // x: nunca sobrescribe
        $gzip = deflate_init(ZLIB_ENCODING_GZIP, ['level' => 6]);

        if ($handle === false || $gzip === false) {
            throw new BackupException("No se pudo crear {$path} (¿ya existe?).");
        }

        chmod($path, 0600);
        $this->handle = $handle;
        $this->gzip = $gzip;
        $this->plainHash = hash_init('sha256');
        $this->cipherHash = hash_init('sha256');
        [$this->state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
        $this->put(self::MAGIC.$header);
    }

    public function write(string $data): void
    {
        hash_update($this->plainHash, $data);
        $this->plainBytes += strlen($data);
        $this->buffer .= deflate_add($this->gzip, $data, ZLIB_NO_FLUSH);

        while (strlen($this->buffer) > self::CHUNK) {
            $this->frame(substr($this->buffer, 0, self::CHUNK), SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE);
            $this->buffer = substr($this->buffer, self::CHUNK);
        }
    }

    /** @return array{plain_sha256: string, plain_bytes: int, sha256: string, bytes: int} */
    public function finish(): array
    {
        $this->buffer .= deflate_add($this->gzip, '', ZLIB_FINISH);
        $this->frame($this->buffer, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);
        $bytes = (int) ftell($this->handle);

        if (! fflush($this->handle) || ! fsync($this->handle) || ! fclose($this->handle)) {
            throw new BackupException('No se pudo terminar de escribir el respaldo (¿disco lleno?).');
        }

        return [
            'plain_sha256' => hash_final($this->plainHash),
            'plain_bytes' => $this->plainBytes,
            'sha256' => hash_final($this->cipherHash),
            'bytes' => $bytes,
        ];
    }

    public function abort(): void
    {
        if (is_resource($this->handle)) {
            fclose($this->handle);
        }
    }

    private function frame(string $plain, int $tag): void
    {
        $cipher = sodium_crypto_secretstream_xchacha20poly1305_push($this->state, $plain, $this->context, $tag);
        $this->put(pack('N', strlen($cipher)).$cipher);
    }

    private function put(string $bytes): void
    {
        if (fwrite($this->handle, $bytes) !== strlen($bytes)) {
            throw new BackupException('No se pudo escribir el respaldo (¿disco lleno?).');
        }

        hash_update($this->cipherHash, $bytes);
    }
}
