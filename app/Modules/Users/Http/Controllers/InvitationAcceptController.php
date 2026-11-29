<?php

namespace App\Modules\Users\Http\Controllers;

use App\Core\Tenancy\Middleware\ResolveCompanyContext;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Users\Services\InvitationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Aceptación de invitaciones. Si el correo invitado ya tiene cuenta, debe
 * iniciar sesión con ella; si no, crea su cuenta aquí (el correo queda
 * verificado porque el enlace llegó a esa dirección).
 */
class InvitationAcceptController extends Controller
{
    public function __construct(private readonly InvitationService $invitations) {}

    public function show(Request $request, string $token): View
    {
        $found = $this->invitations->findPending($token);
        abort_if($found === null, 404);

        [$invitation, $company] = $found;
        $existingAccount = User::query()->where('email', $invitation->email)->exists();

        return view('invitations.accept', [
            'token' => $token,
            'invitation' => $invitation,
            'company' => $company,
            'existingAccount' => $existingAccount,
            'currentUser' => $request->user(),
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $found = $this->invitations->findPending($token);
        abort_if($found === null, 404);
        [$invitation] = $found;

        /** @var User|null $user */
        $user = $request->user();

        if ($user === null) {
            if (User::query()->where('email', $invitation->email)->exists()) {
                return redirect()->route('login')->with('status', 'Inicia sesión con '.$invitation->email.' y vuelve a abrir el enlace de la invitación.');
            }

            $data = $request->validate([
                'name' => ['required', 'string', 'max:120'],
                'password' => ['required', 'confirmed', Password::defaults()],
            ]);

            $user = DB::transaction(function () use ($data, $invitation, $token): User {
                $user = new User;
                $user->forceFill([
                    'name' => $data['name'],
                    'email' => $invitation->email,
                    'password' => $data['password'],
                    'email_verified_at' => now(),
                    'status' => User::ACTIVE,
                ])->save();

                Auth::login($user);
                $this->invitations->accept($token, $user);

                return $user;
            });
            $request->session()->regenerate();
        } else {
            $this->invitations->accept($token, $user);
        }

        $request->session()->put(ResolveCompanyContext::SESSION_COMPANY, $invitation->company_id);
        $request->session()->forget(ResolveCompanyContext::SESSION_BRANCH);

        return redirect()->route('dashboard')->with('status', 'Te uniste a la empresa.');
    }
}
