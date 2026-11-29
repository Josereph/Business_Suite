<?php

namespace App\Core\Support;

use RuntimeException;

/**
 * Error de negocio con un mensaje seguro para mostrar al usuario.
 * bootstrap/app.php lo convierte en respuesta: redirección con el mensaje
 * (web) o JSON uniforme (API), con el código HTTP indicado.
 */
class UserFacingException extends RuntimeException
{
    public function __construct(string $message, private readonly int $status = 422)
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }
}
