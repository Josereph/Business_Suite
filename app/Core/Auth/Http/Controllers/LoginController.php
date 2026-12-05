<?php

namespace App\Core\Auth\Http\Controllers;

use App\Core\Auth\AuthEventLogger;
use App\Core\Auth\TrustedDevices;
use App\Core\Tenancy\Middleware\ResolveCompanyContext;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Inicio y cierre de sesión.
 *
 * - Respuesta genérica: no revela si el correo existe.
 * - Límite por cuenta+cliente (5 intentos) con bloqueo creciente. El cliente es la IP o,
 *   si el navegador es de confianza para la cuenta (TrustedDevices), ese dispositivo.
 * - Límite por cuenta (10 fallos en 15 min desde cualquier IP) que bloquea solo a los
 *   navegadores que no son de confianza: un atacante no puede dejar fuera al dueño de la
 *   cuenta fallando a propósito con su correo. En un equipo nuevo basta restablecer la
 *   contraseña, que marca ese navegador como de confianza.
 * - Rotación del identificador de sesión al entrar (contra fijación de sesión).
 */
class LoginController extends Controller
{
    private const PER_PAIR = 5;

    private const PER_ACCOUNT = 10;

    public function __construct(
        private readonly AuthEventLogger $events,
        private readonly TrustedDevices $devices,
    ) {}

    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:191'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $email = mb_strtolower($credentials['email']);
        $user = User::query()->where('email', $email)->first();

        // En un dispositivo de confianza para esta cuenta, el límite es solo del dispositivo:
        // los fallos de terceros (otras IP, otros navegadores) no lo bloquean.
        $device = $user !== null ? $this->devices->deviceFor($request, $user) : null;
        $client = $device !== null ? 'device:'.$device : 'ip:'.$request->ip();
        $pairKey = 'login-pair:'.hash('sha256', $email.'|'.$client);
        $lockKey = 'login-lock-level:'.hash('sha256', $email.'|'.$client);
        $accountKey = 'login-account-untrusted:'.hash('sha256', $email);

        $blocked = RateLimiter::tooManyAttempts($pairKey, self::PER_PAIR)
            || ($device === null && RateLimiter::tooManyAttempts($accountKey, self::PER_ACCOUNT));

        if ($blocked) {
            $seconds = max(RateLimiter::availableIn($pairKey), $device === null ? RateLimiter::availableIn($accountKey) : 0);
            $this->events->log(AuthEventLogger::LOCKOUT, null, $email);

            throw ValidationException::withMessages([
                'email' => 'Demasiados intentos. Espera '.ceil($seconds / 60).' minuto(s) e inténtalo de nuevo, o restablece tu contraseña.',
            ]);
        }

        $valid = Auth::validate(['email' => $email, 'password' => $credentials['password']]);

        if ($user === null) {
            // Mismo costo de cómputo que una cuenta existente: el tiempo no revela si el correo existe.
            Hash::make($credentials['password']);
        }

        if (! $valid || $user === null || ! $user->isActive()) {
            // Espera creciente: cada bloqueo consecutivo duplica la duración (1, 2, 4… hasta 32 min).
            $level = (int) RateLimiter::attempts($lockKey);
            $attempts = RateLimiter::hit($pairKey, 60 * (2 ** min($level, 5)));

            if ($device === null) {
                RateLimiter::hit($accountKey, 15 * 60);
            }

            if ($attempts >= self::PER_PAIR) {
                RateLimiter::hit($lockKey, 24 * 3600);
            }

            $this->events->log(AuthEventLogger::LOGIN_FAILED, $user?->id, $email);

            throw ValidationException::withMessages(['email' => 'Las credenciales no son válidas.']);
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        $this->devices->trust($request, $user);

        RateLimiter::clear($pairKey);
        RateLimiter::clear($lockKey);
        $user->forceFill(['last_login_at' => now()])->save();
        $this->events->log(AuthEventLogger::LOGIN, $user->id, $email);

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $userId = Auth::id();
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->forget([ResolveCompanyContext::SESSION_COMPANY, ResolveCompanyContext::SESSION_BRANCH]);

        if ($userId !== null) {
            $this->events->log(AuthEventLogger::LOGOUT, (int) $userId);
        }

        return redirect()->route('login');
    }
}
