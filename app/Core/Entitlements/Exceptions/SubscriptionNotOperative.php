<?php

namespace App\Core\Entitlements\Exceptions;

use App\Core\Support\UserFacingException;

class SubscriptionNotOperative extends UserFacingException
{
    public function __construct()
    {
        parent::__construct('La suscripción de la empresa no está activa. Puedes consultar tus datos, pero no registrar cambios hasta regularizarla.', 402);
    }
}
