<?php

namespace Tests\Feature\Users;

use App\Core\Authorization\Models\Role;
use App\Core\Tenancy\Models\Company;
use App\Models\User;
use App\Modules\Users\Notifications\InvitationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Support\InteractsWithTenancy;
use Tests\TestCase;

class InvitationTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    /** @return array{0: User, 1: Company, 2: string} owner, company, token */
    private function invite(string $email = 'cajera@example.test', string $template = 'cashier'): array
    {
        [$owner, $company] = $this->createCompany();
        $role = $this->inCompany($company, fn () => Role::query()->where('template_code', $template)->firstOrFail());

        $this->actingInCompany($owner, $company)
            ->post(route('invitations.store'), ['email' => $email, 'role' => $role->ulid, 'all_branches' => 1])
            ->assertSessionHas('status');

        $token = '';
        Notification::assertSentTo(new AnonymousNotifiable, InvitationNotification::class, function (InvitationNotification $n, array $channels, AnonymousNotifiable $notifiable) use (&$token, $email) {
            $token = (string) last(explode('/', $n->url));

            return $notifiable->routes['mail'] === $email;
        });

        // La persona invitada abre el enlace sin la sesión del propietario.
        $this->app['auth']->forgetGuards();

        return [$owner, $company, $token];
    }

    public function test_invitation_token_is_stored_hashed_and_accepting_creates_a_verified_member(): void
    {
        [, $company, $token] = $this->invite();

        $this->assertSame(hash('sha256', $token), DB::table('invitations')->value('token_hash'));
        $this->assertFalse(DB::table('invitations')->where('token_hash', $token)->exists());

        $this->post(route('invitations.accept', $token), [
            'name' => 'Carla Cajera', 'password' => 'clave-segura-2026', 'password_confirmation' => 'clave-segura-2026',
        ])->assertRedirect(route('dashboard'));

        $user = User::query()->where('email', 'cajera@example.test')->firstOrFail();
        $this->assertNotNull($user->email_verified_at);
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(DB::table('memberships')->where('company_id', $company->id)->where('user_id', $user->id)->where('status', 'active')->exists());
        $this->assertSame(1, $this->auditCount($company, 'invitation.accepted'));
    }

    public function test_tokens_are_single_use(): void
    {
        [, , $token] = $this->invite();
        $data = ['name' => 'Carla', 'password' => 'clave-segura-2026', 'password_confirmation' => 'clave-segura-2026'];

        $this->post(route('invitations.accept', $token), $data)->assertRedirect();
        auth()->logout();

        $this->get(route('invitations.show', $token))->assertNotFound();
        $this->post(route('invitations.accept', $token), $data)->assertNotFound();
        $this->assertSame(1, DB::table('memberships')->join('users', 'users.id', '=', 'memberships.user_id')->where('users.email', 'cajera@example.test')->count());
    }

    public function test_expired_and_revoked_invitations_are_rejected(): void
    {
        [, , $token] = $this->invite();
        $this->travel(8)->days();
        $this->get(route('invitations.show', $token))->assertNotFound();

        $this->travelBack();
        [$owner, $company, $token2] = $this->invite('otra@example.test');
        $invitation = DB::table('invitations')->where('token_hash', hash('sha256', $token2))->first();
        $this->actingInCompany($owner, $company)->delete(route('invitations.destroy', $invitation->ulid))->assertSessionHas('status');
        auth()->logout();
        $this->get(route('invitations.show', $token2))->assertNotFound();
    }

    public function test_an_existing_account_must_log_in_as_the_invited_email(): void
    {
        $invited = User::factory()->create(['email' => 'cajera@example.test']);
        $intruder = User::factory()->create();
        [, $company, $token] = $this->invite();

        $this->actingAs($intruder)->post(route('invitations.accept', $token))->assertSessionHas('error');
        $this->assertFalse(DB::table('memberships')->where('company_id', $company->id)->where('user_id', $intruder->id)->exists());

        $this->actingAs($invited)->post(route('invitations.accept', $token))->assertRedirect(route('dashboard'));
        $this->assertTrue(DB::table('memberships')->where('company_id', $company->id)->where('user_id', $invited->id)->exists());
    }

    public function test_seat_limit_counts_members_and_pending_invitations(): void
    {
        // Plan inicial: 5 usuarios. Propietario + 4 invitaciones = 5; la sexta se rechaza.
        [$owner, $company] = $this->createCompany();
        $role = $this->inCompany($company, fn () => Role::query()->where('template_code', 'seller')->firstOrFail());

        foreach (range(1, 4) as $i) {
            $this->actingInCompany($owner, $company)
                ->post(route('invitations.store'), ['email' => "v{$i}@example.test", 'role' => $role->ulid, 'all_branches' => 1])
                ->assertSessionHas('status');
        }

        $this->actingInCompany($owner, $company)
            ->post(route('invitations.store'), ['email' => 'v5@example.test', 'role' => $role->ulid, 'all_branches' => 1])
            ->assertSessionHas('error');

        $this->assertSame(4, DB::table('invitations')->where('company_id', $company->id)->count());
    }
}
