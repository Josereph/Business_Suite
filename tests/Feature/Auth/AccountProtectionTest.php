<?php

namespace Tests\Feature\Auth;

use App\Core\Auth\Notifications\AccountAlreadyExistsNotification;
use App\Core\Auth\Notifications\VerifyEmailNotification;
use App\Core\Auth\TrustedDevices;
use App\Core\Tenancy\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Tests\Support\InteractsWithTenancy;
use Tests\TestCase;

/**
 * Frente A — protección de cuentas:
 * - El registro no revela si un correo ya tiene cuenta.
 * - Un atacante no puede bloquear a propósito la cuenta de otra persona.
 * - El correo no se puede cambiar al restablecer la contraseña desde el enlace.
 */
class AccountProtectionTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Sleep::fake();
    }

    // ------------------------------------------------------------------ Registro

    public function test_registration_answers_the_same_whether_or_not_the_email_has_an_account(): void
    {
        [$owner] = $this->createCompany();
        $originalHash = $owner->password;
        config(['business.registration_min_duration_ms' => 10_000]); // siempre más que el trabajo real

        $existing = $this->register(strtoupper($owner->email), 'Empresa Intrusa');
        $new = $this->register('nueva@example.test', 'Empresa Nueva');

        foreach ([$existing, $new] as $response) {
            $response->assertRedirect(route('register.sent'))->assertSessionHasNoErrors();
        }
        $this->assertGuest();

        // Correo existente: nada cambia; solo el dueño del buzón se entera.
        $this->assertSame($originalHash, $owner->fresh()?->password);
        $this->assertFalse(Company::query()->where('trade_name', 'Empresa Intrusa')->exists());
        Notification::assertSentTo($owner, AccountAlreadyExistsNotification::class);
        Notification::assertNotSentTo($owner, VerifyEmailNotification::class);
        $this->assertTrue(DB::table('auth_events')->where('user_id', $owner->id)->where('event', 'registration_duplicate')->exists());

        // Correo nuevo: cuenta y empresa creadas, confirmación enviada.
        $user = User::query()->where('email', 'nueva@example.test')->firstOrFail();
        $this->assertTrue(Company::query()->where('trade_name', 'Empresa Nueva')->exists());
        Notification::assertSentTo($user, VerifyEmailNotification::class);
        Notification::assertNotSentTo($user, AccountAlreadyExistsNotification::class);

        // Las dos respuestas se igualan en duración con el Timebox.
        Sleep::assertSleptTimes(2);

        // La página siguiente muestra el mismo mensaje en ambos casos.
        $this->get(route('register.sent'))->assertOk()->assertSee('nueva@example.test');
    }

    // ------------------------------------------------------------------ Bloqueo de cuentas

    public function test_an_attacker_cannot_lock_the_owner_out_of_a_trusted_browser(): void
    {
        [$owner] = $this->createCompany();
        $device = $this->loginAndKeepDevice($owner);

        $this->attackFromManyIps($owner->email, 15);

        // Un navegador sin confianza queda bloqueado (el límite por cuenta sigue protegiendo)...
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->post(route('login.store'), ['email' => $owner->email, 'password' => $this->testPassword()])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        // ...pero el dueño entra desde su navegador de confianza.
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->withCookie(TrustedDevices::COOKIE, $device)
            ->post(route('login.store'), ['email' => $owner->email, 'password' => $this->testPassword()])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($owner);
    }

    public function test_password_reset_lets_the_owner_in_from_a_new_browser_during_an_attack(): void
    {
        [$owner] = $this->createCompany();
        $this->attackFromManyIps($owner->email, 15);
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);

        $token = Password::createToken($owner);
        $this->get(route('password.reset', ['token' => $token, 'email' => $owner->email]))->assertOk();
        $reset = $this->post(route('password.update'), ['token' => $token, 'password' => 'nueva-clave-2026', 'password_confirmation' => 'nueva-clave-2026'])
            ->assertRedirect(route('login'));

        $device = $reset->getCookie(TrustedDevices::COOKIE)?->getValue();
        $this->assertIsString($device, 'El restablecimiento debe marcar el navegador como de confianza');

        $this->withCookie(TrustedDevices::COOKIE, $device)
            ->post(route('login.store'), ['email' => $owner->email, 'password' => 'nueva-clave-2026'])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($owner);
    }

    public function test_a_trusted_browser_keeps_its_own_attempt_limit(): void
    {
        [$owner] = $this->createCompany();
        $device = $this->loginAndKeepDevice($owner);
        $this->withCookie(TrustedDevices::COOKIE, $device);

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.store'), ['email' => $owner->email, 'password' => 'incorrecta']);
        }

        $this->post(route('login.store'), ['email' => $owner->email, 'password' => $this->testPassword()])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_a_forged_or_foreign_trusted_device_cookie_is_ignored(): void
    {
        [$owner] = $this->createCompany();
        [$other] = $this->createCompany('Otra Empresa');
        $othersDevice = $this->loginAndKeepDevice($other);

        $this->attackFromManyIps($owner->email, 15);
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);

        // Cookie de confianza de OTRA cuenta: no sirve para esta.
        $this->withCookie(TrustedDevices::COOKIE, $othersDevice)
            ->post(route('login.store'), ['email' => $owner->email, 'password' => $this->testPassword()])
            ->assertSessionHasErrors('email');

        // Cookie fabricada sin la clave de la aplicación: se descarta.
        $this->withUnencryptedCookie(TrustedDevices::COOKIE, (string) json_encode(['d' => str_repeat('a', 40), 'u' => [$owner->id]]))
            ->post(route('login.store'), ['email' => $owner->email, 'password' => $this->testPassword()])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    // ------------------------------------------------------------------ Restablecimiento

    public function test_the_reset_form_shows_the_email_from_the_link_without_an_editable_field(): void
    {
        [$owner] = $this->createCompany();
        $token = Password::createToken($owner);

        $this->get(route('password.reset', ['token' => $token, 'email' => $owner->email]))
            ->assertOk()
            ->assertSee($owner->email)
            ->assertDontSee('name="email"', false)
            ->assertSee('readonly', false);
    }

    public function test_the_email_posted_with_the_reset_form_is_ignored(): void
    {
        [$owner] = $this->createCompany();
        $attacker = User::factory()->create();
        $ownerHash = $owner->password;

        // El atacante abre SU enlace y envía el formulario con el correo de otra persona.
        $token = Password::createToken($attacker);
        $this->get(route('password.reset', ['token' => $token, 'email' => $attacker->email]))->assertOk();
        $this->post(route('password.update'), [
            'token' => $token, 'email' => $owner->email, 'password' => 'nueva-clave-2026', 'password_confirmation' => 'nueva-clave-2026',
        ])->assertRedirect(route('login'));

        // Se aplicó al correo del enlace, nunca al enviado en el formulario.
        $this->assertTrue(Hash::check('nueva-clave-2026', (string) $attacker->fresh()?->password));
        $this->assertSame($ownerHash, $owner->fresh()?->password);
    }

    public function test_saving_a_new_password_requires_opening_the_link_first(): void
    {
        [$owner] = $this->createCompany();
        $token = Password::createToken($owner);

        $this->post(route('password.update'), [
            'token' => $token, 'email' => $owner->email, 'password' => 'nueva-clave-2026', 'password_confirmation' => 'nueva-clave-2026',
        ])->assertSessionHasErrors('token');

        $this->assertFalse(Hash::check('nueva-clave-2026', (string) $owner->fresh()?->password));
    }

    // ------------------------------------------------------------------ Apoyo

    private function register(string $email, string $tradeName): TestResponse
    {
        return $this->post(route('register.store'), [
            'trade_name' => $tradeName, 'name' => 'Persona', 'email' => $email,
            'password' => 'clave-segura-2026', 'password_confirmation' => 'clave-segura-2026', 'terms' => '1',
        ]);
    }

    /** Inicia sesión, guarda la cookie de dispositivo de confianza y cierra la sesión. */
    private function loginAndKeepDevice(User $user): string
    {
        $response = $this->post(route('login.store'), ['email' => $user->email, 'password' => $this->testPassword()])
            ->assertRedirect(route('dashboard'));
        $device = $response->getCookie(TrustedDevices::COOKIE)?->getValue();
        $this->assertIsString($device, 'El inicio de sesión debe marcar el navegador como de confianza');
        $this->post(route('logout'));
        $this->assertGuest();

        return $device;
    }

    /** Fallos deliberados con el correo de la víctima, cada uno desde una IP distinta y sin cookies. */
    private function attackFromManyIps(string $email, int $attempts): void
    {
        for ($i = 1; $i <= $attempts; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "203.0.113.{$i}"])
                ->post(route('login.store'), ['email' => $email, 'password' => 'adivinanza-'.$i])
                ->assertSessionHasErrors('email');
        }
    }
}
