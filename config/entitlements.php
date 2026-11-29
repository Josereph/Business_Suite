<?php

/*
|--------------------------------------------------------------------------
| Catálogo de características de plan (entitlements)
|--------------------------------------------------------------------------
|
| `php artisan business:sync-catalog` sincroniza este catálogo con la tabla
| features. Los planes, sus límites y precios se administran en la base de
| datos (panel de plataforma), no en código.
|
| El plan "inicial" es PROVISIONAL: existe para que el registro funcione
| mientras falta la matriz comercial del documento original (pendiente P1).
| Sus valores no son una decisión comercial.
|
*/

return [

    'features' => [
        'users.max' => ['limit', 'Usuarios activos'],
        'branches.max' => ['limit', 'Sucursales activas'],
        'points_of_sale.max' => ['limit', 'Puntos de venta activos'],
    ],

    'bootstrap_plan' => [
        'code' => 'inicial',
        'name' => 'Inicial (provisional)',
        'trial_days' => 30,
        'features' => [
            'users.max' => 5,
            'branches.max' => 2,
            'points_of_sale.max' => 4,
        ],
    ],

    // Plan que recibe una empresa al registrarse.
    'registration_plan' => env('BUSINESS_REGISTRATION_PLAN', 'inicial'),

];
