<?php

namespace App\Core\Entitlements\Exceptions;

use App\Core\Support\UserFacingException;

class PlanLimitReached extends UserFacingException
{
    public function __construct(public readonly string $feature, public readonly int $limit)
    {
        parent::__construct(sprintf(
            'Tu plan permite como máximo %d (%s). Cambia de plan o archiva registros que ya no uses.',
            $limit,
            (string) (config("entitlements.features.{$feature}.1") ?? $feature),
        ), 403);
    }
}
