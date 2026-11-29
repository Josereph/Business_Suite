<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Barrera contra pruebas destructivas fuera del entorno de pruebas.
     *
     * Las pruebas recrean la base de datos. Si por error se cargara la
     * configuración de desarrollo o producción, se aborta antes de tocar nada.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $env = $app['config']->get('app.env');
        $connection = $app['config']->get('database.default');
        $database = (string) $app['config']->get("database.connections.{$connection}.database");

        if ($env !== 'testing' || ! str_ends_with($database, '_test')) {
            throw new RuntimeException(sprintf(
                'Pruebas abortadas: APP_ENV=%s, base=%s. Se requiere APP_ENV=testing y una base cuyo nombre termine en "_test".',
                $env,
                $database,
            ));
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Las pruebas de backend no dependen de los recursos compilados: el job
        // "frontend" de la CI verifica la compilación por separado (hallazgo H-002).
        $this->withoutVite();
    }
}
