<?php

namespace App\Core\Auth;

use App\Core\Tenancy\Models\Company;
use App\Models\User;
use App\Modules\Companies\Services\CompanyProvisioner;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;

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
}
