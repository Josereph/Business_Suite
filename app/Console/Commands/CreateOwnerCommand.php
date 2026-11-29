<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Companies\Services\CompanyProvisioner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Crea una empresa y su propietario inicial de forma segura (prompt Fase 2 §8):
 * no se fija ni se muestra ninguna contraseña. El propietario recibe un
 * enlace de un solo uso para definirla, y su correo queda verificado al usarlo.
 */
class CreateOwnerCommand extends Command
{
    protected $signature = 'business:create-owner {--email=} {--name=} {--company=} {--plan=}';

    protected $description = 'Crea una empresa y su usuario propietario, y envía el enlace para definir la contraseña';

    public function handle(CompanyProvisioner $provisioner): int
    {
        $email = mb_strtolower((string) ($this->option('email') ?: $this->ask('Correo del propietario')));
        $name = (string) ($this->option('name') ?: $this->ask('Nombre del propietario'));
        $companyName = (string) ($this->option('company') ?: $this->ask('Nombre comercial de la empresa'));

        $validator = Validator::make(
            ['email' => $email, 'name' => $name, 'company' => $companyName],
            ['email' => ['required', 'email:rfc', 'max:191', 'unique:users,email'], 'name' => ['required', 'max:120'], 'company' => ['required', 'max:150']],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = DB::transaction(function () use ($email, $name, $companyName, $provisioner): User {
            $user = new User;
            // Contraseña aleatoria que nadie conoce: el propietario define la suya con el enlace.
            $user->forceFill(['name' => $name, 'email' => $email, 'password' => Str::password(48), 'status' => User::ACTIVE])->save();
            $provisioner->provision($user, ['trade_name' => $companyName], $this->option('plan') ?: null);

            return $user;
        });

        $status = Password::broker()->sendResetLink(['email' => $user->email]);
        $this->info("Empresa '{$companyName}' creada. Enlace para definir la contraseña enviado a {$email} ({$status}).");

        return self::SUCCESS;
    }
}
