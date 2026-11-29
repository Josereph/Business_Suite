<?php

/*
|--------------------------------------------------------------------------
| Catálogo global de permisos y plantillas de roles iniciales
|--------------------------------------------------------------------------
|
| El catálogo es global (Fase 0: "Permisos: catálogo global. Roles: por
| empresa"). `php artisan business:sync-catalog` lo sincroniza con la tabla
| permissions. Cada módulo agrega aquí sus permisos al implementarse.
|
| Las plantillas crean los roles iniciales de cada empresa nueva. Después,
| cada empresa los edita libremente: no sustituyen al sistema de permisos.
| Los patrones admiten comodín final (p. ej. "branches.*").
|
*/

return [

    'catalog' => [
        // Empresa y configuración
        'company.view' => ['company', 'Ver los datos de la empresa'],
        'company.update' => ['company', 'Modificar los datos y la configuración de la empresa'],

        // Sucursales y puntos de venta
        'branches.view' => ['branches', 'Ver sucursales'],
        'branches.manage' => ['branches', 'Crear, editar y archivar sucursales'],
        'pos.view' => ['branches', 'Ver puntos de venta'],
        'pos.manage' => ['branches', 'Crear, editar y archivar puntos de venta'],

        // Usuarios, roles e invitaciones
        'users.view' => ['users', 'Ver usuarios de la empresa'],
        'users.invite' => ['users', 'Invitar usuarios'],
        'users.manage' => ['users', 'Suspender usuarios y cambiar sus roles y sucursales'],
        'roles.view' => ['users', 'Ver roles y permisos'],
        'roles.manage' => ['users', 'Crear y editar roles'],

        // Auditoría
        'audit.view' => ['audit', 'Consultar la bitácora de auditoría'],

        // Suscripción
        'subscription.view' => ['subscription', 'Ver el plan y la suscripción'],
    ],

    'role_templates' => [
        'owner' => [
            'name' => 'Propietario',
            'description' => 'Acceso total. Siempre debe existir al menos uno.',
            'is_owner' => true,
            'permissions' => ['*'],
        ],
        'admin' => [
            'name' => 'Administrador',
            'description' => 'Administra la empresa, salvo la transferencia de propiedad.',
            'permissions' => ['*'],
        ],
        'manager' => [
            'name' => 'Gerente',
            'description' => 'Supervisa la operación de las sucursales asignadas.',
            'permissions' => ['company.view', 'branches.view', 'pos.view', 'users.view', 'roles.view', 'audit.view'],
        ],
        'supervisor' => [
            'name' => 'Supervisor',
            'description' => 'Autoriza operaciones de su sucursal.',
            'permissions' => ['company.view', 'branches.view', 'pos.view', 'users.view'],
        ],
        'cashier' => [
            'name' => 'Cajero',
            'description' => 'Opera la caja y el punto de venta.',
            'permissions' => ['company.view', 'branches.view', 'pos.view'],
        ],
        'seller' => [
            'name' => 'Vendedor',
            'description' => 'Registra cotizaciones y ventas.',
            'permissions' => ['company.view', 'branches.view'],
        ],
        'inventory' => [
            'name' => 'Encargado de inventario',
            'description' => 'Administra existencias, transferencias y conteos.',
            'permissions' => ['company.view', 'branches.view'],
        ],
        'purchasing' => [
            'name' => 'Compras',
            'description' => 'Gestiona proveedores, órdenes y recepciones.',
            'permissions' => ['company.view', 'branches.view'],
        ],
        'finance' => [
            'name' => 'Finanzas',
            'description' => 'Tesorería, cuentas por cobrar y por pagar, y gastos.',
            'permissions' => ['company.view', 'branches.view', 'subscription.view'],
        ],
        'viewer' => [
            'name' => 'Consulta',
            'description' => 'Solo lectura.',
            'permissions' => ['company.view', 'branches.view', 'pos.view'],
        ],
    ],

];
