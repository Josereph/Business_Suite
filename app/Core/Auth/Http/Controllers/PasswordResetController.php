<?php

namespace App\Core\Auth\Http\Controllers;

use App\Core\Auth\AuthEventLogger;
use App\Core\Auth\TrustedDevices;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

/**
 * Recuperación de contraseña. El broker de Laravel guarda el token con hash,
 * con vencimiento (config/auth.php) y lo elimina al usarlo (uso único).
 * La respuesta es la misma exista o no el correo (contra enumeración).
 */
class PasswordResetController extends Controller
{
    private const SESSION_KEY = 'password_reset_link';

    public function __construct(
        private readonly AuthEventLogger $events,
        private readonly TrustedDevices $devices,
    ) {}

    public function request(): View
    {
        return view('auth.forgot-password');
    }

    public function email(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'string', 'email', 'max:191']]);
        $email = mb_strtolower((string) $request->input('email'));

        $user = User::query()->where('email', $email)->first();

        if ($user !== null && $user->isActive()) {
            Password::broker()->sendResetLink(['email' => $email]);
        }

        $this->events->log(AuthEventLogger::PASSWORD_RESET_REQUESTED, $user?->id, $email);

        return back()->with('status', 'Si el correo pertenece a una cuenta, recibirás un enlace para restablecer la contraseña.');
    }

    /**
     * El correo viene del enlace y queda fijo: se guarda en la sesión ligado al token
     * y el formulario solo lo muestra. Al guardar se usa el de la sesión, nunca uno
     * enviado en el formulario.
     */
    public function edit(Request $request, string $token): View
    {
        $email = mb_strtolower(mb_substr((string) $request->query('email'), 0, 191));
        $request->session()->put(self::SESSION_KEY, ['token' => hash('sha256', $token), 'email' => $email]);

        return view('auth.reset-password', ['token' => $token, 'email' => $email]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $token = (string) $request->input('token');
        $link = $request->session()->get(self::SESSION_KEY);
        $email = is_array($link) && hash_equals((string) ($link['token'] ?? ''), hash('sha256', $token)) ? (string) ($link['email'] ?? '') : '';

        if ($email === '') {
            return back()->withErrors(['token' => 'Abre de nuevo el enlace que te enviamos por correo.']);
        }

        $status = Password::broker()->reset(
            [
                'email' => $email,
                'password' => (string) $request->input('password'),
                'password_confirmation' => (string) $request->input('password_confirmation'),
                'token' => $token,
            ],
            function (User $user, string $password) use ($request): void {
                DB::transaction(function () use ($user, $password): void {
                    $user->forceFill([
                        'password' => $password,
                        'remember_token' => Str::random(60),
                        // El enlace llegó al correo: queda verificado.
                        'email_verified_at' => $user->email_verified_at ?? now(),
                    ])->save();
                    // Cierra todas las sesiones abiertas con la contraseña anterior.
                    DB::table('sessions')->where('user_id', $user->id)->delete();
                });

                $this->events->log(AuthEventLogger::PASSWORD_RESET, $user->id, $user->email);
                event(new PasswordReset($user));
                // Quien abrió el enlace controla el correo: este navegador queda como de
                // confianza y no lo afectan los bloqueos provocados por terceros.
                $this->devices->trust($request, $user);
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors(['token' => 'El enlace no es válido o ya venció. Solicita uno nuevo.']);
        }

        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('login')->with('status', 'Contraseña actualizada. Ya puedes iniciar sesión.');
    }
}
