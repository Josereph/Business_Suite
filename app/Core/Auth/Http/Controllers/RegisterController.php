<?php

namespace App\Core\Auth\Http\Controllers;

use App\Core\Auth\RegistrationService;
use App\Core\Tenancy\Middleware\ResolveCompanyContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Registro de empresa y propietario. Se puede cerrar al público con
 * BUSINESS_REGISTRATION_OPEN=false (Fase 0: la apertura al público es de la Fase 5).
 */
class RegisterController extends Controller
{
    public function create(): View
    {
        abort_unless((bool) config('business.registration_open'), 404);

        return view('auth.register');
    }

    public function store(Request $request, RegistrationService $registration): RedirectResponse
    {
        abort_unless((bool) config('business.registration_open'), 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'trade_name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email:rfc', 'max:191', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'terms' => ['accepted'],
        ], [
            'email.unique' => 'Ya existe una cuenta con ese correo. Inicia sesión o recupera tu contraseña.',
            'terms.accepted' => 'Debes aceptar los términos de uso.',
        ]);

        [$user, $company] = $registration->register([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'trade_name' => $data['trade_name'],
        ]);

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put(ResolveCompanyContext::SESSION_COMPANY, $company->id);

        return redirect()->route('verification.notice');
    }
}
