<?php

namespace Tests\Feature\Auth;

use App\Core\Auth\Notifications\ResetPasswordNotification;
use App\Core\Auth\Notifications\VerifyEmailNotification;
use App\Core\Tenancy\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Sleep;
use Tests\Support\InteractsWithTenancy;
use Tests\TestCase;

class RegistrationAndLoginTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Sleep::fake(); // el Timebox del registro no espera de verdad en las pruebas
    }

    public function test_registration_provisions_a_complete_company_in_one_transaction(): void
    {
        $this->post(route('register.store'), [
            'trade_name' => 'Distribuidora El Pino',
            'name' => 'Ana Pérez',
            'email' => 'Ana@Example.test',
            'password' => 'clave-segura-2026',
            'password_confirmation' => 'clave-segura-2026',
            'terms' => '1',
        ])->assertRedirect(route('register.sent'));
        $this->assertGuest(); // entra con su contraseña tras confirmar el correo

        $user = User::query()->where('email', 'ana@example.test')->firstOrFail();
        $this->assertStringStartsWith('$argon2id$', $user->password);
        $company = Company::query()->where('trade_name', 'Distribuidora El Pino')->firstOrFail();

        $this->assertSame(10, DB::table('roles')->where('company_id', $company->id)->count());
        $this->assertSame(1, DB::table('branches')->where('company_id', $company->id)->count());
        $this->assertSame(1, DB::table('points_of_sale')->where('company_id', $company->id)->count());
        $this->assertSame('trialing', DB::table('subscriptions')->where('company_id', $company->id)->value('status'));
        $this->assertTrue(DB::table('membership_roles')
            ->join('roles', 'roles.id', '=', 'membership_roles.role_id')
            ->join('memberships', 'memberships.id', '=', 'membership_roles.membership_id')
            ->where('memberships.user_id', $user->id)->where('roles.is_owner', true)->exists());
        $this->assertSame(1, $this->auditCount($company, 'company.created'));

        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_failed_provisioning_leaves_nothing_behind(): void
    {
        DB::table('plans')->update(['is_active' => false]); // fuerza el fallo al buscar el plan

        try {
            $this->withoutExceptionHandling()->post(route('register.store'), [
                'trade_name' => 'Fallida', 'name' => 'X', 'email' => 'x@example.test',
                'password' => 'clave-segura-2026', 'password_confirmation' => 'clave-segura-2026', 'terms' => '1',
            ]);
            $this->fail('Se esperaba una excepción');
        } catch (\RuntimeException) {
        }

        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, Company::query()->count());
    }

    public function test_unverified_users_cannot_enter_the_company_area_until_they_verify(): void
    {
        [$owner, $company] = $this->createCompany(owner: User::factory()->unverified()->create());

        $this->actingInCompany($owner, $company)->get(route('dashboard'))->assertRedirect(route('verification.notice'));

        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $owner->id, 'hash' => sha1($owner->email)]);
        $this->actingInCompany($owner, $company)->get($url)->assertRedirect(route('dashboard'));
        $this->assertNotNull($owner->fresh()?->email_verified_at);

        $this->actingInCompany($owner, $company)->get(route('dashboard'))->assertOk();
    }

    public function test_login_regenerates_the_session_and_answers_generically_on_failure(): void
    {
        [$owner] = $this->createCompany();

        $unknown = $this->from(route('login'))->post(route('login.store'), ['email' => 'nadie@example.test', 'password' => 'x']);
        $wrong = $this->from(route('login'))->post(route('login.store'), ['email' => $owner->email, 'password' => 'incorrecta']);

        $unknown->assertSessionHasErrors(['email' => 'Las credenciales no son válidas.']);
        $wrong->assertSessionHasErrors(['email' => 'Las credenciales no son válidas.']);
        $this->assertGuest();

        $before = session()->getId();
        $this->post(route('login.store'), ['email' => strtoupper($owner->email), 'password' => $this->testPassword()])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($owner);
        $this->assertNotSame($before, session()->getId(), 'El id de sesión debe rotar al iniciar sesión');
        $this->assertTrue(DB::table('auth_events')->where('user_id', $owner->id)->where('event', 'login')->exists());
    }

    public function test_repeated_failures_lock_the_account_even_with_the_right_password(): void
    {
        [$owner] = $this->createCompany();

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.store'), ['email' => $owner->email, 'password' => 'incorrecta']);
        }

        $this->post(route('login.store'), ['email' => $owner->email, 'password' => $this->testPassword()])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertTrue(DB::table('auth_events')->where('event', 'lockout')->exists());
    }

    public function test_disabled_users_cannot_log_in(): void
    {
        [$owner] = $this->createCompany();
        $owner->forceFill(['status' => User::DISABLED])->save();

        $this->post(route('login.store'), ['email' => $owner->email, 'password' => $this->testPassword()])
            ->assertSessionHasErrors(['email' => 'Las credenciales no son válidas.']);
        $this->assertGuest();
    }

    public function test_password_reset_token_is_hashed_single_use_and_closes_sessions(): void
    {
        [$owner] = $this->createCompany();
        DB::table('sessions')->insert(['id' => 'sesion-vieja', 'user_id' => $owner->id, 'payload' => '', 'last_activity' => time()]);

        $this->post(route('password.email'), ['email' => $owner->email])->assertSessionHas('status');
        $this->post(route('password.email'), ['email' => 'nadie@example.test'])->assertSessionHas('status'); // misma respuesta

        $token = null;
        Notification::assertSentTo($owner, ResetPasswordNotification::class, function (ResetPasswordNotification $n) use (&$token) {
            $token = $n->token;

            return true;
        });

        $stored = (string) DB::table('password_reset_tokens')->where('email', $owner->email)->value('token');
        $this->assertNotSame($token, $stored);
        $this->assertTrue(Hash::check((string) $token, $stored));

        $link = route('password.reset', ['token' => $token, 'email' => $owner->email]);
        $payload = ['token' => $token, 'password' => 'nueva-clave-2026', 'password_confirmation' => 'nueva-clave-2026'];
        $this->get($link)->assertOk();
        $this->post(route('password.update'), $payload)->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('nueva-clave-2026', (string) $owner->fresh()?->password));
        $this->assertSame(0, DB::table('sessions')->where('user_id', $owner->id)->count());

        // Segundo uso del mismo token (abriendo otra vez el enlace): rechazado.
        $payload['password'] = $payload['password_confirmation'] = 'otra-clave-2026';
        $this->get($link)->assertOk();
        $this->post(route('password.update'), $payload)->assertSessionHasErrors('token');
        $this->assertTrue(Hash::check('nueva-clave-2026', (string) $owner->fresh()?->password));
    }

    public function test_expired_reset_tokens_are_rejected(): void
    {
        [$owner] = $this->createCompany();
        $token = Password::createToken($owner);
        $this->get(route('password.reset', ['token' => $token, 'email' => $owner->email]))->assertOk();
        $this->travel(61)->minutes();

        $this->post(route('password.update'), [
            'token' => $token, 'password' => 'nueva-clave-2026', 'password_confirmation' => 'nueva-clave-2026',
        ])->assertSessionHasErrors('token');
        $this->assertFalse(Hash::check('nueva-clave-2026', (string) $owner->fresh()?->password));
    }

    public function test_changing_password_closes_other_sessions_and_sessions_can_be_revoked(): void
    {
        [$owner, $company] = $this->createCompany();
        DB::table('sessions')->insert([
            ['id' => 'otra-1', 'user_id' => $owner->id, 'payload' => '', 'last_activity' => time()],
            ['id' => 'otra-2', 'user_id' => $owner->id, 'payload' => '', 'last_activity' => time()],
        ]);

        $this->actingInCompany($owner, $company)
            ->delete(route('account.sessions.destroy', hash('sha256', 'otra-1')))
            ->assertSessionHas('status');
        $this->assertFalse(DB::table('sessions')->where('id', 'otra-1')->exists());

        // La clave de otra persona no se puede cerrar: 404.
        DB::table('sessions')->insert(['id' => 'ajena', 'user_id' => User::factory()->create()->id, 'payload' => '', 'last_activity' => time()]);
        $this->actingInCompany($owner, $company)->delete(route('account.sessions.destroy', hash('sha256', 'ajena')))->assertNotFound();

        $this->actingInCompany($owner, $company)->put(route('account.password'), [
            'current_password' => $this->testPassword(),
            'password' => 'nueva-clave-2026',
            'password_confirmation' => 'nueva-clave-2026',
        ])->assertSessionHas('status');

        $this->assertFalse(DB::table('sessions')->where('id', 'otra-2')->exists());
        $this->assertTrue(DB::table('sessions')->where('id', 'ajena')->exists());
    }

    public function test_logout_invalidates_the_session(): void
    {
        [$owner, $company] = $this->createCompany();

        $this->actingInCompany($owner, $company)->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
