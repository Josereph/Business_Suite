<?php

namespace App\Modules\Users\Services;

use App\Core\Audit\AuditLogger;
use App\Core\Authorization\Models\Role;
use App\Core\Entitlements\EntitlementService;
use App\Core\Support\UserFacingException;
use App\Core\Tenancy\CompanyContext;
use App\Core\Tenancy\MembershipDirectory;
use App\Core\Tenancy\Models\Company;
use App\Core\Tenancy\Models\Membership;
use App\Models\User;
use App\Modules\Branches\Models\Branch;
use App\Modules\Users\Models\Invitation;
use App\Modules\Users\Notifications\InvitationNotification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Invitaciones: token aleatorio de 256 bits, guardado como SHA-256,
 * con vencimiento y uso único (Fase 0 §6).
 */
class InvitationService
{
    public const VALID_DAYS = 7;

    public function __construct(
        private readonly CompanyContext $context,
        private readonly AccessService $access,
        private readonly EntitlementService $entitlements,
        private readonly AuditLogger $audit,
        private readonly MembershipDirectory $directory,
    ) {}

    /**
     * @param  list<int>  $branchIds
     */
    public function invite(string $email, Role $role, bool $allBranches, array $branchIds): Invitation
    {
        $email = mb_strtolower(trim($email));
        $this->access->assertActorCanGrantRole($role);

        $existingUser = User::query()->where('email', $email)->first();

        if ($existingUser !== null && Membership::query()->where('user_id', $existingUser->id)->exists()) {
            throw new UserFacingException('Esa persona ya pertenece a la empresa. Puedes cambiar sus roles desde su ficha.');
        }

        $branches = $allBranches ? [] : Branch::query()->whereIn('id', $branchIds)->where('status', Branch::ACTIVE)->pluck('id')->map(fn ($id) => (int) $id)->all();

        if (! $allBranches && ($branches === [] || count($branches) !== count(array_unique($branchIds)))) {
            throw new UserFacingException('Asigna al menos una sucursal válida o todas.');
        }

        return DB::transaction(function () use ($email, $role, $allBranches, $branches): Invitation {
            // Una nueva invitación al mismo correo reemplaza a la pendiente.
            Invitation::query()->where('email', $email)->whereNull('accepted_at')->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            $this->entitlements->assertCanAdd('users.max', $this->access->seatsInUse());

            $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

            $invitation = new Invitation;
            $invitation->fill([
                'email' => $email,
                'role_id' => $role->id,
                'all_branches' => $allBranches,
                'branch_ids' => $allBranches ? null : $branches,
                'expires_at' => now()->addDays(self::VALID_DAYS),
            ]);
            $invitation->forceFill([
                'token_hash' => hash('sha256', $token),
                'invited_by_user_id' => Auth::id(),
            ])->save();

            $this->audit->record('invitation.created', $invitation, null, [
                'email' => $email, 'role' => $role->name, 'all_branches' => $allBranches, 'branches' => $branches,
            ]);

            $company = $this->context->company();
            Notification::route('mail', $email)->notify(new InvitationNotification(
                $company->trade_name,
                $role->name,
                (string) Auth::user()?->getAttribute('name'),
                route('invitations.show', ['token' => $token]),
                $invitation->expires_at->setTimezone($company->timezone)->format('d/m/Y H:i'),
            ));

            return $invitation;
        });
    }

    public function revoke(Invitation $invitation): void
    {
        if (! $invitation->isPending()) {
            throw new UserFacingException('La invitación ya no está pendiente.');
        }

        DB::transaction(function () use ($invitation): void {
            $invitation->forceFill(['revoked_at' => now()])->save();
            $this->audit->record('invitation.revoked', $invitation, null, ['email' => $invitation->email]);
        });
    }

    /**
     * Busca una invitación pendiente por token. Devuelve la empresa para
     * poder fijar el contexto; null si no existe, venció, se usó o se revocó.
     *
     * @return array{0: Invitation, 1: Company}|null
     */
    public function findPending(#[\SensitiveParameter] string $token): ?array
    {
        $row = DB::table('invitations')->where('token_hash', hash('sha256', $token))->first(['id', 'company_id']);

        if ($row === null) {
            return null;
        }

        $company = Company::query()->find($row->company_id);

        if ($company === null || ! $company->isActive()) {
            return null;
        }

        /** @var Invitation|null $invitation */
        $invitation = $this->context->runAs($company, null, fn () => Invitation::query()->with('role')->find($row->id));

        return $invitation !== null && $invitation->isPending() ? [$invitation, $company] : null;
    }

    /**
     * Acepta la invitación para $user. El correo del usuario debe coincidir.
     * Se bloquea la fila de la invitación: dos aceptaciones simultáneas no crean dos membresías.
     */
    public function accept(#[\SensitiveParameter] string $token, User $user): Company
    {
        $found = $this->findPending($token);

        if ($found === null) {
            throw new UserFacingException('La invitación no es válida o ya venció.', 404);
        }

        [$invitation, $company] = $found;

        if (mb_strtolower($user->email) !== $invitation->email) {
            throw new UserFacingException('Esta invitación es para otro correo. Inicia sesión con la cuenta invitada.', 403);
        }

        return $this->context->runAs($company, null, function () use ($invitation, $user, $company): Company {
            return DB::transaction(function () use ($invitation, $user, $company): Company {
                /** @var Invitation $locked */
                $locked = Invitation::query()->lockForUpdate()->findOrFail($invitation->id);

                if (! $locked->isPending()) {
                    throw new UserFacingException('La invitación ya fue utilizada.', 409);
                }

                if ($this->directory->activeMembership($user, $company->id) !== null || Membership::query()->where('user_id', $user->id)->exists()) {
                    throw new UserFacingException('Ya perteneces a esta empresa.', 409);
                }

                $this->entitlements->assertOperative();

                $membership = new Membership;
                $membership->forceFill([
                    'user_id' => $user->id,
                    'status' => Membership::STATUS_ACTIVE,
                    'all_branches' => $locked->all_branches,
                ])->save();
                $membership->roles()->attach($locked->role_id, ['company_id' => $company->id]);

                if (! $locked->all_branches) {
                    $valid = Branch::query()->whereIn('id', $locked->branch_ids ?? [])->where('status', Branch::ACTIVE)->pluck('id')->all();
                    $membership->branches()->attach(array_fill_keys($valid, ['company_id' => $company->id]));
                }

                $locked->forceFill(['accepted_at' => now()])->save();

                $this->context->set($company, $membership);
                $this->audit->record('invitation.accepted', $locked, null, ['user_id' => $user->id, 'membership_id' => $membership->id]);

                return $company;
            });
        });
    }
}
