<?php

namespace App\Core\Entitlements\Middleware;

use App\Core\Entitlements\EntitlementService;
use App\Core\Entitlements\Exceptions\SubscriptionNotOperative;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Con la suscripción suspendida, cancelada o vencida, la empresa puede
 * consultar sus datos pero no registrar cambios. Se evalúa en cada solicitud,
 * así que una suscripción que vence durante una sesión activa (CR8) bloquea
 * la siguiente operación de escritura.
 */
class EnsureSubscriptionOperative
{
    public function __construct(private readonly EntitlementService $entitlements) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethodSafe() && ! $this->entitlements->isOperative()) {
            throw new SubscriptionNotOperative;
        }

        return $next($request);
    }
}
