<?php

namespace App\Core\Auth\Http\Controllers;

use App\Core\Auth\AuthEventLogger;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Cuenta personal: cambio de contraseña, sesiones activas y cierre remoto.
 */
class AccountController extends Controller
{
    public function __construct(private readonly AuthEventLogger $events) {}

    public function security(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $currentId = $request->session()->getId();

        $sessions = DB::table('sessions')
            ->where('user_id', $user->id)
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn (object $s) => (object) [
                'key' => hash('sha256', (string) $s->id), // el id real de sesión nunca se muestra
                'ip' => $s->ip_address,
                'agent' => $s->user_agent,
                'last_activity' => Carbon::createFromTimestamp((int) $s->last_activity),
                'current' => hash_equals((string) $s->id, $currentId),
            ]);

        $events = DB::table('auth_events')->where('user_id', $user->id)->orderByDesc('id')->limit(15)->get();

        return view('account.security', compact('user', 'sessions', 'events'));
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults(), 'different:current_password'],
        ]);

        DB::transaction(function () use ($user, $request): void {
            $user->forceFill(['password' => (string) $request->input('password')])->save();
            DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
        });

        $request->session()->regenerate();
        $this->events->log(AuthEventLogger::PASSWORD_CHANGED, $user->id, $user->email);

        return back()->with('status', 'Contraseña actualizada. Se cerraron tus demás sesiones.');
    }

    public function destroySession(Request $request, string $key): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $currentId = $request->session()->getId();

        $target = DB::table('sessions')->where('user_id', $user->id)->pluck('id')
            ->first(fn ($id) => hash_equals(hash('sha256', (string) $id), $key));

        abort_if($target === null, 404);

        if (hash_equals((string) $target, $currentId)) {
            return back()->with('error', 'Para cerrar la sesión actual usa "Cerrar sesión".');
        }

        DB::table('sessions')->where('user_id', $user->id)->where('id', $target)->delete();
        $this->events->log(AuthEventLogger::SESSION_REVOKED, $user->id);

        return back()->with('status', 'Sesión cerrada.');
    }

    public function destroyOtherSessions(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $request->validate(['current_password' => ['required', 'current_password']]);

        $count = DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
        $this->events->log(AuthEventLogger::SESSION_REVOKED, $user->id);

        return back()->with('status', "Se cerraron {$count} sesión(es).");
    }
}
