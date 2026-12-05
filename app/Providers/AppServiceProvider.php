<?php

namespace App\Providers;

use App\Core\Authorization\PermissionResolver;
use App\Core\Entitlements\EntitlementService;
use App\Core\Tenancy\CompanyContext;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // "scoped": una instancia por solicitud o por trabajo en cola; Laravel la
        // descarta entre trabajos, así el contexto de una empresa no se filtra a otra.
        $this->app->scoped(CompanyContext::class);
        $this->app->scoped(PermissionResolver::class);
        $this->app->scoped(EntitlementService::class);
    }

    public function boot(): void
    {
        // Atributos no declarados, carga diferida silenciosa y asignación masiva
        // sin $fillable fallan en desarrollo y pruebas en vez de pasar inadvertidos.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Permisos del catálogo: se evalúan siempre en el servidor contra la
        // membresía del contexto. Las demás habilidades siguen su política.
        Gate::before(function (User $user, string $ability): ?bool {
            if (! PermissionResolver::isCatalogPermission($ability)) {
                return null;
            }

            $context = app(CompanyContext::class);

            return $context->has() && $context->membership()?->user_id === $user->id
                && app(PermissionResolver::class)->allows($ability);
        });

        // migrate:fresh, refresh, reset, rollback y db:wipe solo en pruebas (H-010).
        DB::prohibitDestructiveCommands(! $this->app->environment('testing'));

        // @money(valor, decimales): formato de presentación, escapado y sin float.
        Blade::directive('money', fn (string $expression): string => "<?php echo e(\\App\\Core\\Money\\Dec::format({$expression})); ?>");

        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(10)->letters()->numbers()->uncompromised()
            : Password::min(10)->letters()->numbers());

        // Por IP. El bloqueo por cuenta (con espera creciente) lo aplica LoginController.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(30)->by('login-ip:'.$request->ip()));

        RateLimiter::for('auth-mail', fn (Request $request) => [
            Limit::perMinute(3)->by('auth-mail:'.mb_strtolower((string) $request->input('email'))),
            Limit::perMinute(10)->by('auth-mail-ip:'.$request->ip()),
        ]);

        // Guardar la nueva contraseña: el correo ya no viaja en el formulario, se limita por enlace e IP.
        RateLimiter::for('password-reset', fn (Request $request) => [
            Limit::perMinute(5)->by('pw-reset-token:'.hash('sha256', (string) $request->input('token'))),
            Limit::perMinute(10)->by('pw-reset-ip:'.$request->ip()),
        ]);

        RateLimiter::for('register', fn (Request $request) => Limit::perHour(10)->by('register:'.$request->ip()));

        RateLimiter::for('invitations', fn (Request $request) => Limit::perMinute(20)->by('inv:'.$request->ip()));

        Vite::useCspNonce();
        Paginator::useBootstrapFive();
    }
}
