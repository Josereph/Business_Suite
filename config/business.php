<?php

/*
|--------------------------------------------------------------------------
| BUSINESS SUITE — valores regionales por defecto
|--------------------------------------------------------------------------
|
| Son los valores iniciales que recibe una empresa nueva. Cada empresa
| puede cambiarlos en su configuración; el sistema siempre lee el valor de
| la empresa, no este archivo, salvo cuando aún no existe contexto.
|
| La zona horaria de la aplicación (config/app.php) es UTC: todas las
| marcas de tiempo se guardan en UTC y cada documento guarda además su
| fecha comercial en la zona horaria de la empresa.
|
*/

return [

    'default_timezone' => env('BUSINESS_DEFAULT_TIMEZONE', 'America/El_Salvador'),

    'default_currency' => env('BUSINESS_DEFAULT_CURRENCY', 'USD'),

    'default_country' => env('BUSINESS_DEFAULT_COUNTRY', 'SV'),

    'default_locale' => env('BUSINESS_DEFAULT_LOCALE', 'es_SV'),

    'default_date_format' => env('BUSINESS_DEFAULT_DATE_FORMAT', 'd/m/Y'),

    // Registro público de empresas (Fase 0: se construye antes y se abre al público en la fase comercial).
    'registration_open' => (bool) env('BUSINESS_REGISTRATION_OPEN', true),

    // Duración mínima de la respuesta del registro: iguala el caso "correo nuevo" (aprovisiona la
    // empresa) con el caso "correo existente" (solo avisa), para no revelar cuáles tienen cuenta.
    'registration_min_duration_ms' => (int) env('BUSINESS_REGISTRATION_MIN_MS', 1500),

    // Dispositivos de confianza en el inicio de sesión: un navegador donde el usuario ya entró
    // (o restableció su contraseña) no queda bloqueado por los intentos fallidos de terceros.
    'trusted_device_days' => (int) env('BUSINESS_TRUSTED_DEVICE_DAYS', 180),

    /*
    | Escalas numéricas aprobadas (Fase 0, sección 4). Cualquier cambio requiere ADR.
    */
    'scales' => [
        'price' => 4,      // DECIMAL(19,4)
        'total' => 2,      // DECIMAL(19,2)
        'avg_cost' => 6,   // DECIMAL(19,6)
        'quantity' => 4,   // DECIMAL(18,4)
    ],

];
