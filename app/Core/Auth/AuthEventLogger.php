<?php

namespace App\Core\Auth;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Historial de eventos de autenticación (sin company_id: la identidad es global).
 * Nunca guarda contraseñas ni tokens.
 */
class AuthEventLogger
{
    public const LOGIN = 'login';

    public const LOGIN_FAILED = 'login_failed';

    public const LOCKOUT = 'lockout';

    public const LOGOUT = 'logout';

    public const PASSWORD_RESET_REQUESTED = 'password_reset_requested';

    public const PASSWORD_RESET = 'password_reset';

    public const PASSWORD_CHANGED = 'password_changed';

    public const EMAIL_VERIFIED = 'email_verified';

    public const SESSION_REVOKED = 'session_revoked';

    public const REGISTERED = 'registered';

    /** Alguien intentó registrarse con un correo que ya tiene cuenta. */
    public const REGISTRATION_DUPLICATE = 'registration_duplicate';

    public const COMPANY_SWITCHED = 'company_switched';

    public function __construct(private readonly Request $request) {}

    public function log(string $event, ?int $userId, ?string $email = null): void
    {
        DB::table('auth_events')->insert([
            'user_id' => $userId,
            'event' => $event,
            'email' => $email !== null ? mb_strtolower(mb_substr($email, 0, 191)) : null,
            'ip_address' => $this->request->ip(),
            'user_agent' => mb_substr((string) $this->request->userAgent(), 0, 255),
        ]);
    }
}
