<?php

namespace Tests\Feature\Environment;

use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ApplicationBootTest extends TestCase
{
    public function test_public_home_renders(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('BUSINESS SUITE');
    }

    public function test_health_endpoint_responds(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_passwords_are_hashed_with_argon2id(): void
    {
        $hash = Hash::make('una-contraseña-de-prueba');

        $this->assertStringStartsWith('$argon2id$', $hash);
        $this->assertTrue(Hash::check('una-contraseña-de-prueba', $hash));
    }

    public function test_application_stores_time_in_utc_with_business_timezone_configured(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
        $this->assertSame('America/El_Salvador', config('business.default_timezone'));
        $this->assertSame('USD', config('business.default_currency'));
    }
}
