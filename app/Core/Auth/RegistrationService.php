<?php

namespace App\Core\Auth;

use App\Core\Auth\Notifications\AccountAlreadyExistsNotification;
use App\Core\Tenancy\Models\Company;
use App\Models\User;
use App\Modules\Companies\Services\CompanyProvisioner;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Registro de empresa y propietario (prompt Fase 2 §8).
 * Usuario, empresa y todo su aprovisionamiento se confirman juntos.
 */
class RegistrationService
{
    public function __construct(
        private readonly CompanyProvisioner $provisioner,
        private readonly AuthEventLogger $events,
    ) {}

    /**
     * Punto de entrada del formulario público: el resultado visible es el mismo
     * exista o no el correo. Si ya existe, no se crea nada y se avisa por correo
     * al dueño de la cuenta (contra enumeración de cuentas).
     *
     * @param  array{name: string, email: string, password: string, trade_name: string}  $data
     */
    public function registerOrNotifyExisting(array $data): void
    {
        $email = mb_strtolower($data['email']);
        $existing = User::query()->where('email', $email)->first();

        if ($existing !== null) {
            $this->notifyExisting($existing);

            return;
        }

        try {
            $this->register($data);
        } catch (UniqueConstraintViolationException $e) {
            // Dos registros simultáneos con el mismo correo: el segundo se trata como duplicado.
            $existing = User::query()->where('email', $email)->first() ?? throw $e;
            $this->notifyExisting($existing);
        }
    }

    /**
     * @param  array{name: string, email: string, password: string, trade_name: string}  $data
     * @return array{0: User, 1: Company}
     */
    public function register(array $data): array
    {
        [$user, $company] = DB::transaction(function () use ($data): array {
            $user = new User;
            $user->forceFill([
                'name' => $data['name'],
                'email' => mb_strtolower($data['email']),
                'password' => $data['password'],
                'status' => User::ACTIVE,
            ])->save();

            $company = $this->provisioner->provision($user, ['trade_name' => $data['trade_name']]);

            $this->events->log(AuthEventLogger::REGISTERED, $user->id, $user->email);

            return [$user, $company];
        });

        // La notificación de verificación se encola con afterCommit.
        event(new Registered($user));

        return [$user, $company];
    }

    private function notifyExisting(User $user): void
    {
        // Mismo costo de hash que un registro real (el resto lo iguala el Timebox del controlador).
        Hash::make(Str::random(40));
        $user->notify(new AccountAlreadyExistsNotification);
        $this->events->log(AuthEventLogger::REGISTRATION_DUPLICATE, $user->id, $user->email);
    }
}
