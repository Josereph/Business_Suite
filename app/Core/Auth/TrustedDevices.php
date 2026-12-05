<?php

namespace App\Core\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * Dispositivos de confianza para el inicio de sesión (patrón "device cookie" de OWASP).
 *
 * Un navegador donde el usuario ya inició sesión, o restableció su contraseña desde
 * el enlace del correo, recibe una cookie cifrada y autenticada con la clave de la
 * aplicación (EncryptCookies) que lo identifica como de confianza para esa cuenta.
 *
 * El bloqueo por cuenta (muchos fallos desde cualquier IP) se aplica solo a los
 * navegadores que NO son de confianza. Así, un atacante que falla a propósito con
 * el correo de otra persona no puede impedirle entrar desde su propio equipo, y si
 * la víctima está en un equipo nuevo, le basta restablecer la contraseña.
 * Un dispositivo de confianza conserva su propio límite de intentos.
 */
class TrustedDevices
{
    public const COOKIE = 'bs_trusted_device';

    /** Cuentas recordadas por navegador (equipos compartidos). */
    private const MAX_USERS = 5;

    /**
     * Identificador del dispositivo si es de confianza para el usuario; null si no lo es.
     */
    public function deviceFor(Request $request, User $user): ?string
    {
        $data = $this->read($request);

        return $data !== null && in_array($user->id, $data['u'], true) ? $data['d'] : null;
    }

    /** Marca el navegador actual como de confianza para el usuario. */
    public function trust(Request $request, User $user): void
    {
        $data = $this->read($request) ?? ['d' => Str::random(40), 'u' => []];
        $users = array_values(array_filter($data['u'], fn (int $id) => $id !== $user->id));
        $users[] = $user->id;
        $data['u'] = array_slice($users, -self::MAX_USERS);

        Cookie::queue(Cookie::make(
            self::COOKIE,
            (string) json_encode($data),
            max(1, (int) config('business.trusted_device_days', 180)) * 24 * 60,
            '/',
            config('session.domain'),
            config('session.secure'),
            true,
            false,
            'lax',
        ));
    }

    /** @return array{d: string, u: list<int>}|null */
    private function read(Request $request): ?array
    {
        $raw = $request->cookie(self::COOKIE);

        if (! is_string($raw) || $raw === '') {
            return null;
        }

        $data = json_decode($raw, true);

        if (! is_array($data) || ! is_string($data['d'] ?? null) || strlen($data['d']) !== 40 || ! is_array($data['u'] ?? null)) {
            return null;
        }

        $users = [];
        foreach ($data['u'] as $id) {
            if (is_int($id)) {
                $users[] = $id;
            }
        }

        return ['d' => $data['d'], 'u' => $users];
    }
}
