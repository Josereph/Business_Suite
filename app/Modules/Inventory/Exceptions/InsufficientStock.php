<?php

namespace App\Modules\Inventory\Exceptions;

use App\Core\Support\UserFacingException;

class InsufficientStock extends UserFacingException
{
    public function __construct(public readonly string $productName, public readonly string $available, public readonly string $requested)
    {
        parent::__construct("Existencia insuficiente de «{$productName}»: disponible {$available}, solicitado {$requested}. No se registró ningún cambio.", 409);
    }
}
