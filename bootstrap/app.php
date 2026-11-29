<?php

use App\Core\Entitlements\Middleware\EnsureSubscriptionOperative;
use App\Core\Support\UserFacingException;
use App\Core\Tenancy\Middleware\ResolveCompanyContext;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [SecurityHeaders::class]);

        $middleware->alias([
            'tenant' => ResolveCompanyContext::class,
            'subscription' => EnsureSubscriptionOperative::class,
        ]);

        // El contexto de empresa debe existir ANTES de resolver los modelos de la URL:
        // así un identificador de otra empresa da 404 por el filtro obligatorio.
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: ResolveCompanyContext::class,
        );
        $middleware->appendToPriorityList(
            after: ResolveCompanyContext::class,
            append: EnsureSubscriptionOperative::class,
        );

        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Errores de negocio: mensaje seguro para el usuario, sin detalles internos.
        $exceptions->render(function (UserFacingException $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], $e->status());
            }

            if ($e->status() === 404) {
                abort(404);
            }

            return back()->withInput($request->except(['password', 'password_confirmation', 'current_password']))
                ->with('error', $e->getMessage());
        });

        $exceptions->dontFlash(['password', 'password_confirmation', 'current_password']);
    })->create();
