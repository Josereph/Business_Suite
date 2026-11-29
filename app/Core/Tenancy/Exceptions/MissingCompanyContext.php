<?php

namespace App\Core\Tenancy\Exceptions;

use RuntimeException;

/**
 * Se lanza cuando se consulta o se crea un registro de empresa sin contexto.
 * Es una barrera: un descuido no debe convertirse en una consulta sin filtro.
 */
class MissingCompanyContext extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Operación de empresa sin contexto de empresa.');
    }
}
