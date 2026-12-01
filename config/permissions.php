<?php

/*
|--------------------------------------------------------------------------
| Catálogo global de permisos y plantillas de roles iniciales
|--------------------------------------------------------------------------
|
| El catálogo es global (Fase 0: "Permisos: catálogo global. Roles: por
| empresa"). `php artisan business:sync-catalog` lo sincroniza con la tabla
| permissions y concede los permisos NUEVOS a los roles creados desde una
| plantilla que los incluya (no vuelve a dar permisos que una empresa quitó).
|
| Los patrones de las plantillas admiten comodín final (p. ej. "sales.*").
|
*/

return [

    'catalog' => [
        // Inicio
        'dashboard.view' => ['dashboard', 'Ver indicadores del negocio en el inicio'],

        // Empresa y configuración
        'company.view' => ['company', 'Ver los datos de la empresa'],
        'company.update' => ['company', 'Modificar los datos y la configuración de la empresa'],
        'taxes.manage' => ['company', 'Configurar impuestos'],
        'payment_methods.manage' => ['company', 'Configurar métodos de pago'],

        // Sucursales y puntos de venta
        'branches.view' => ['branches', 'Ver sucursales'],
        'branches.manage' => ['branches', 'Crear, editar y archivar sucursales'],
        'pos.view' => ['branches', 'Ver puntos de venta'],
        'pos.manage' => ['branches', 'Crear, editar y archivar puntos de venta'],

        // Catálogo
        'catalog.view' => ['catalog', 'Ver productos y servicios'],
        'catalog.manage' => ['catalog', 'Crear, editar y archivar productos, categorías, marcas y unidades'],
        'catalog.prices' => ['catalog', 'Cambiar precios de venta'],
        'catalog.import' => ['catalog', 'Importar productos desde CSV'],
        'catalog.costs' => ['catalog', 'Ver costos y márgenes'],

        // Terceros
        'customers.view' => ['parties', 'Ver clientes'],
        'customers.manage' => ['parties', 'Crear y editar clientes'],
        'customers.credit' => ['parties', 'Asignar crédito y límites a clientes'],
        'suppliers.view' => ['parties', 'Ver proveedores'],
        'suppliers.manage' => ['parties', 'Crear y editar proveedores'],

        // Inventario
        'inventory.view' => ['inventory', 'Ver existencias y kardex'],
        'inventory.adjust' => ['inventory', 'Registrar ajustes, entradas y mermas'],
        'inventory.transfer' => ['inventory', 'Despachar y recibir transferencias'],
        'inventory.count' => ['inventory', 'Registrar conteos físicos'],
        'inventory.count.approve' => ['inventory', 'Aprobar conteos físicos y aplicar diferencias'],

        // Caja y tesorería
        'cash.operate' => ['cash', 'Abrir, operar y cerrar su caja'],
        'cash.view' => ['cash', 'Ver todas las sesiones de caja'],
        'cash.movements' => ['cash', 'Registrar entradas y retiros de efectivo'],

        // Ventas
        'sales.create' => ['sales', 'Vender en el punto de venta'],
        'sales.view' => ['sales', 'Ver ventas'],
        'sales.discount' => ['sales', 'Aplicar descuentos'],
        'sales.credit' => ['sales', 'Vender al crédito'],
        'sales.credit.override' => ['sales', 'Autorizar ventas que exceden el límite de crédito'],
        'sales.void' => ['sales', 'Anular ventas'],
        'sales.return' => ['sales', 'Registrar devoluciones de clientes'],
        'quotes.manage' => ['sales', 'Crear y gestionar cotizaciones'],

        // Compras
        'purchases.view' => ['purchases', 'Ver compras y órdenes'],
        'purchases.manage' => ['purchases', 'Crear órdenes de compra y registrar compras'],
        'purchases.receive' => ['purchases', 'Recibir mercadería'],
        'purchases.return' => ['purchases', 'Devolver mercadería a proveedores'],

        // Cuentas
        'receivables.view' => ['accounts', 'Ver cuentas por cobrar'],
        'receivables.collect' => ['accounts', 'Registrar cobros a clientes'],
        'payables.view' => ['accounts', 'Ver cuentas por pagar'],
        'payables.pay' => ['accounts', 'Registrar pagos a proveedores'],

        // Gastos
        'expenses.view' => ['expenses', 'Ver gastos'],
        'expenses.manage' => ['expenses', 'Registrar gastos'],

        // Reportes
        'reports.view' => ['reports', 'Ver reportes'],
        'reports.export' => ['reports', 'Exportar reportes'],

        // Usuarios, roles e invitaciones
        'users.view' => ['users', 'Ver usuarios de la empresa'],
        'users.invite' => ['users', 'Invitar usuarios'],
        'users.manage' => ['users', 'Suspender usuarios y cambiar sus roles y sucursales'],
        'roles.view' => ['users', 'Ver roles y permisos'],
        'roles.manage' => ['users', 'Crear y editar roles'],

        // Auditoría y suscripción
        'audit.view' => ['audit', 'Consultar la bitácora de auditoría'],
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
            'permissions' => [
                'dashboard.view', 'company.view', 'branches.view', 'pos.view', 'users.view', 'roles.view', 'audit.view',
                'catalog.*', 'customers.*', 'suppliers.*', 'inventory.*', 'cash.*', 'sales.*', 'quotes.manage',
                'purchases.*', 'receivables.*', 'payables.view', 'expenses.*', 'reports.*',
            ],
        ],
        'supervisor' => [
            'name' => 'Supervisor',
            'description' => 'Autoriza operaciones de su sucursal.',
            'permissions' => [
                'dashboard.view', 'company.view', 'branches.view', 'pos.view', 'users.view',
                'catalog.view', 'customers.view', 'customers.manage', 'inventory.view', 'inventory.count', 'inventory.count.approve',
                'cash.*', 'sales.*', 'quotes.manage', 'receivables.view', 'receivables.collect', 'reports.view',
            ],
        ],
        'cashier' => [
            'name' => 'Cajero',
            'description' => 'Opera la caja y el punto de venta.',
            'permissions' => [
                'company.view', 'branches.view', 'pos.view', 'catalog.view', 'customers.view', 'customers.manage',
                'cash.operate', 'sales.create', 'sales.view', 'receivables.collect',
            ],
        ],
        'seller' => [
            'name' => 'Vendedor',
            'description' => 'Registra cotizaciones y ventas.',
            'permissions' => [
                'company.view', 'branches.view', 'catalog.view', 'customers.view', 'customers.manage',
                'inventory.view', 'sales.create', 'sales.view', 'quotes.manage',
            ],
        ],
        'inventory' => [
            'name' => 'Encargado de inventario',
            'description' => 'Administra existencias, transferencias y conteos.',
            'permissions' => [
                'company.view', 'branches.view', 'catalog.view', 'catalog.manage', 'catalog.import', 'catalog.costs',
                'suppliers.view', 'inventory.*', 'purchases.view', 'purchases.receive', 'reports.view',
            ],
        ],
        'purchasing' => [
            'name' => 'Compras',
            'description' => 'Gestiona proveedores, órdenes y recepciones.',
            'permissions' => [
                'company.view', 'branches.view', 'catalog.view', 'catalog.costs', 'suppliers.*', 'inventory.view',
                'purchases.*', 'payables.view', 'reports.view',
            ],
        ],
        'finance' => [
            'name' => 'Finanzas',
            'description' => 'Tesorería, cuentas por cobrar y por pagar, y gastos.',
            'permissions' => [
                'dashboard.view', 'company.view', 'branches.view', 'subscription.view', 'catalog.view', 'catalog.costs',
                'customers.view', 'customers.credit', 'suppliers.view', 'cash.view', 'cash.movements', 'sales.view',
                'purchases.view', 'receivables.*', 'payables.*', 'expenses.*', 'reports.*',
            ],
        ],
        'viewer' => [
            'name' => 'Consulta',
            'description' => 'Solo lectura.',
            'permissions' => [
                'dashboard.view', 'company.view', 'branches.view', 'pos.view', 'catalog.view', 'customers.view',
                'suppliers.view', 'inventory.view', 'sales.view', 'purchases.view', 'receivables.view', 'payables.view',
                'expenses.view', 'reports.view',
            ],
        ],
    ],

];
