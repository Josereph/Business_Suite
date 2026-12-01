<?php

namespace App\Core\Backup;

/**
 * Lector de tar en flujo. Rechaza rutas que escapen del destino, enlaces y
 * cualquier entrada que no sea un archivo, y nunca sobrescribe.
 */
final class TarReader
{
    private string $buffer = '';

    private string $name = '';

    private string $type = '';

    private string $longData = '';

    private ?string $longName = null;

    private int $size = 0;

    private int $remaining = 0;

    private int $padding = 0;

    private bool $ended = false;

    private \HashContext $hash;

    /** @var resource|null */
    private $handle = null;

    /** @var array<string, array{int, string}> */
    private array $tree = [];

    public function __construct(private readonly ?string $destination)
    {
        $this->hash = hash_init('sha256');
    }

    public function feed(string $chunk): void
    {
        $this->buffer .= $chunk;

        while (! $this->ended && $this->step()) {
            continue;
        }
    }

    /** @return array<string, array{int, string}> nombre => [tamaño, sha256] */
    public function finish(): array
    {
        if (! $this->ended || $this->remaining > 0) {
            throw new BackupException('Archivo tar incompleto.');
        }

        return $this->tree;
    }

    /** Procesa lo que pueda; false si necesita más datos. */
    private function step(): bool
    {
        if ($this->remaining > 0) {
            return $this->content();
        }

        if (strlen($this->buffer) < $this->padding + 512) {
            return false;
        }

        $block = substr($this->buffer, $this->padding, 512);
        $this->buffer = substr($this->buffer, $this->padding + 512);
        $this->padding = 0;

        if ($block === str_repeat("\0", 512)) {
            $this->ended = true;

            return false;
        }

        $this->header($block);

        return true;
    }

    private function content(): bool
    {
        $part = substr($this->buffer, 0, $this->remaining);

        if ($part === '') {
            return false;
        }

        $this->buffer = substr($this->buffer, strlen($part));
        $this->remaining -= strlen($part);

        if ($this->type === 'L') {
            $this->longData .= $part;
        } else {
            hash_update($this->hash, $part);
            if ($this->handle !== null && fwrite($this->handle, $part) !== strlen($part)) {
                throw new BackupException('No se pudo escribir un archivo restaurado (¿disco lleno?).');
            }
        }

        if ($this->remaining === 0) {
            $this->close();
        }

        return true;
    }

    private function header(string $block): void
    {
        if (octdec(trim(substr($block, 148, 8), " \0")) !== Tar::checksum($block)) {
            throw new BackupException('Archivo tar dañado.');
        }

        $this->type = $block[156];
        $this->size = (int) octdec(trim(substr($block, 124, 12), " \0"));
        $this->padding = (512 - $this->size % 512) % 512;
        $this->remaining = $this->size;

        if ($this->type === 'L') {
            $this->longData = '';

            return;
        }

        if ($this->type !== '0') {
            throw new BackupException('El archivo contiene un tipo de entrada no permitido.');
        }

        $this->name = $this->longName ?? rtrim(substr($block, 0, 100), "\0");
        $this->longName = null;
        self::assertSafe($this->name);
        $this->hash = hash_init('sha256');

        if ($this->destination !== null) {
            $this->open($this->destination.'/'.$this->name);
        }

        if ($this->size === 0) {
            $this->close();
        }
    }

    private function open(string $target): void
    {
        if (! is_dir(dirname($target)) && ! mkdir(dirname($target), 0700, true)) {
            throw new BackupException('No se pudo crear la carpeta de destino.');
        }

        $handle = @fopen($target, 'xb');

        if ($handle === false) {
            throw new BackupException("El destino ya tiene {$this->name}: no se sobrescribe.");
        }

        chmod($target, 0600);
        $this->handle = $handle;
    }

    private function close(): void
    {
        if ($this->type === 'L') {
            $this->longName = rtrim($this->longData, "\0");

            return;
        }

        $this->tree[$this->name] = [$this->size, hash_final($this->hash)];

        if ($this->handle !== null) {
            fclose($this->handle);
            $this->handle = null;
        }
    }

    private static function assertSafe(string $name): void
    {
        if ($name === '' || str_starts_with($name, '/') || preg_match('/[\\\\:\x00]/', $name) === 1 || in_array('..', explode('/', $name), true)) {
            throw new BackupException('El archivo contiene una ruta no permitida.');
        }
    }
}
