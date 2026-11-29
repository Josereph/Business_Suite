<?php

namespace App\Core\Auth\Http\Controllers;

use App\Core\Auth\AuthEventLogger;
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
    public function __construct(private readonly AuthEventLogger $events) {}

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

    public function edit(Request $request, string $token): View
    {
        return view('auth.reset-password', ['token' => $token, 'email' => (string) $request->query('email')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:191'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = Password::broker()->reset(
            [
                'email' => mb_strtolower((string) $request->input('email')),
                'password' => (string) $request->input('password'),
                'password_confirmation' => (string) $request->input('password_confirmation'),
                'token' => (string) $request->input('token'),
            ],
            function (User $user, string $password): void {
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
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))
                ->withErrors(['email' => 'El enlace no es válido o ya venció. Solicita uno nuevo.']);
        }

        return redirect()->route('login')->with('status', 'Contraseña actualizada. Ya puedes iniciar sesión.');
    }
}
