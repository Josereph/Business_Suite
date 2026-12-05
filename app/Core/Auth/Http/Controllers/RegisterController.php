<?php

namespace App\Core\Auth\Http\Controllers;

use App\Core\Auth\RegistrationService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Timebox;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Registro de empresa y propietario. Se puede cerrar al público con
 * BUSINESS_REGISTRATION_OPEN=false (Fase 0: la apertura al público es de la Fase 5).
 *
 * No revela si un correo ya tiene cuenta: la validación no consulta la tabla de
 * usuarios, la respuesta es la misma redirección en ambos casos, la sesión no se
 * inicia (el propietario entra con su contraseña tras confirmar el correo) y un
 * Timebox iguala la duración de la respuesta. Al dueño de un correo ya registrado
 * se le avisa por correo.
 */
class RegisterController extends Controller
{
    public function create(): View
    {
        abort_unless((bool) config('business.registration_open'), 404);

        return view('auth.register');
    }

    public function store(Request $request, RegistrationService $registration, Timebox $timebox): RedirectResponse
    {
        abort_unless((bool) config('business.registration_open'), 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'trade_name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email:rfc', 'max:191'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'terms' => ['accepted'],
        ], [
            'terms.accepted' => 'Debes aceptar los términos de uso.',
        ]);

        $timebox->call(fn () => $registration->registerOrNotifyExisting([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'trade_name' => $data['trade_name'],
        ]), max(0, (int) config('business.registration_min_duration_ms', 1500)) * 1000);

        return redirect()->route('register.sent')->with('registered_email', mb_strtolower($data['email']));
    }

    public function sent(Request $request): View|RedirectResponse
    {
        $email = $request->session()->get('registered_email');

        return is_string($email) ? view('auth.register-sent', ['email' => $email]) : redirect()->route('register');
    }
}
