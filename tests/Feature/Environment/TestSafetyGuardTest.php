<?php

namespace Tests\Feature\Environment;

use Illuminate\Support\Arr;
use RuntimeException;
use Tests\TestCase;

/**
 * La barrera de tests/TestCase.php debe impedir que la suite arranque sobre una
 * base que no sea de pruebas. El rechazo ocurre antes de abrir cualquier conexión.
 */
class TestSafetyGuardTest extends TestCase
{
    public function test_refuses_to_boot_against_a_non_test_database(): void
    {
        $this->withEnvOverride('DB_DATABASE', 'business_suite', function (): void {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Pruebas abortadas');

            $this->createApplication();
        });
    }

    public function test_refuses_to_boot_outside_testing_environment(): void
    {
        $this->withEnvOverride('APP_ENV', 'production', function (): void {
            $this->expectException(RuntimeException::class);

            $this->createApplication();
        });
    }

    /** @param callable(): void $callback */
    private function withEnvOverride(string $key, string $value, callable $callback): void
    {
        $previous = [$_ENV[$key] ?? null, $_SERVER[$key] ?? null, getenv($key)];

        $_ENV[$key] = $_SERVER[$key] = $value;
        putenv("{$key}={$value}");

        try {
            $callback();
        } finally {
            [$env, $server, $getenv] = $previous;
            $env === null ? Arr::forget($_ENV, $key) : $_ENV[$key] = $env;
            $server === null ? Arr::forget($_SERVER, $key) : $_SERVER[$key] = $server;
            $getenv === false ? putenv($key) : putenv("{$key}={$getenv}");
        }
    }
}
