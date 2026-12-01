@php
    $ctx = app(\App\Core\Tenancy\CompanyContext::class);
    $company = $ctx->company();
    $allowedBranches = $ctx->allowedBranchIds();
    $workBranches = \App\Modules\Branches\Models\Branch::query()
        ->where('status', 'active')
        ->when($allowedBranches !== null, fn ($q) => $q->whereIn('id', $allowedBranches))
        ->orderBy('code')->get(['id', 'ulid', 'code', 'name']);
    $currentBranch = $workBranches->firstWhere('id', $ctx->currentBranchId());
    $companyCount = app(\App\Core\Tenancy\MembershipDirectory::class)->activeFor(auth()->user())->count();
    $nav = [
        ['label' => 'Inicio', 'icon' => 'house', 'route' => 'dashboard', 'match' => 'dashboard', 'can' => null],
        ['label' => 'Punto de venta', 'icon' => 'upc-scan', 'route' => 'pos.terminal', 'match' => 'pos.*', 'can' => 'sales.create'],
        ['label' => 'Mi caja', 'icon' => 'cash-coin', 'route' => 'cash.mine', 'match' => 'cash.*', 'can' => 'cash.operate'],
        ['section' => 'Ventas'],
        ['label' => 'Ventas', 'icon' => 'receipt', 'route' => 'sales.index', 'match' => 'sales.*', 'can' => 'sales.view'],
        ['label' => 'Cotizaciones', 'icon' => 'file-earmark-text', 'route' => 'quotes.index', 'match' => 'quotes.*', 'can' => 'quotes.manage'],
        ['label' => 'Clientes', 'icon' => 'person-vcard', 'route' => 'customers.index', 'match' => 'customers.*', 'can' => 'customers.view'],
        ['label' => 'Cuentas por cobrar', 'icon' => 'wallet2', 'route' => 'receivables.index', 'match' => 'receivables.*', 'can' => 'receivables.view'],
        ['section' => 'Inventario y compras'],
        ['label' => 'Productos', 'icon' => 'box-seam', 'route' => 'products.index', 'match' => ['products.*', 'catalog.*'], 'can' => 'catalog.view'],
        ['label' => 'Existencias', 'icon' => 'boxes', 'route' => 'stock.index', 'match' => ['stock.*', 'adjustments.*', 'transfers.*', 'counts.*'], 'can' => 'inventory.view'],
        ['label' => 'Compras', 'icon' => 'cart-check', 'route' => 'purchases.index', 'match' => ['purchases.*', 'purchase-orders.*'], 'can' => 'purchases.view'],
        ['label' => 'Proveedores', 'icon' => 'truck', 'route' => 'suppliers.index', 'match' => 'suppliers.*', 'can' => 'suppliers.view'],
        ['label' => 'Cuentas por pagar', 'icon' => 'credit-card-2-back', 'route' => 'payables.index', 'match' => 'payables.*', 'can' => 'payables.view'],
        ['section' => 'Finanzas'],
        ['label' => 'Gastos', 'icon' => 'receipt-cutoff', 'route' => 'expenses.index', 'match' => 'expenses.*', 'can' => 'expenses.view'],
        ['label' => 'Reportes', 'icon' => 'bar-chart-line', 'route' => 'reports.show', 'match' => 'reports.*', 'can' => 'reports.view'],
        ['section' => 'Administración'],
        ['label' => 'Empresa', 'icon' => 'building-gear', 'route' => 'company.edit', 'match' => 'company.*', 'can' => 'company.view'],
        ['label' => 'Sucursales', 'icon' => 'shop', 'route' => 'branches.index', 'match' => 'branches.*', 'can' => 'branches.view'],
        ['label' => 'Usuarios', 'icon' => 'people', 'route' => 'users.index', 'match' => 'users.*', 'can' => 'users.view'],
        ['label' => 'Roles y permisos', 'icon' => 'shield-lock', 'route' => 'roles.index', 'match' => 'roles.*', 'can' => 'roles.view'],
        ['label' => 'Métodos de pago', 'icon' => 'credit-card', 'route' => 'payment-methods.index', 'match' => 'payment-methods.*', 'can' => 'payment_methods.manage'],
        ['label' => 'Auditoría', 'icon' => 'journal-text', 'route' => 'audit.index', 'match' => 'audit.*', 'can' => 'audit.view'],
    ];
    // Oculta encabezados de sección sin ningún enlace visible.
    $visible = [];
    foreach ($nav as $i => $item) {
        if (isset($item['section'])) {
            $visible[] = $item;
        } elseif ($item['can'] === null || auth()->user()->can($item['can'])) {
            $visible[] = $item;
        }
    }
    $nav = array_values(array_filter($visible, function ($item, $i) use ($visible) {
        return ! isset($item['section']) || (isset($visible[$i + 1]) && ! isset($visible[$i + 1]['section']));
    }, ARRAY_FILTER_USE_BOTH));
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') · {{ $company->trade_name }} · {{ config('app.name') }}</title>
    @vite(['resources/scss/app.scss', 'resources/js/app.js'])
</head>
<body class="bs-app">
<a href="#contenido" class="visually-hidden-focusable bs-skip">Saltar al contenido</a>

<aside class="bs-sidebar offcanvas-lg offcanvas-start" tabindex="-1" id="bs-sidebar" aria-label="Navegación principal">
    <div class="bs-sidebar__brand">
        <span class="bs-brand-mark__logo" aria-hidden="true"><i class="bi bi-buildings"></i></span>
        <span class="bs-sidebar__product">{{ config('app.name') }}</span>
        <button type="button" class="btn-close btn-close-white d-lg-none ms-auto" data-bs-dismiss="offcanvas" data-bs-target="#bs-sidebar" aria-label="Cerrar menú"></button>
    </div>
    <nav class="bs-sidebar__nav">
        @foreach ($nav as $item)
            @if (isset($item['section']))
                <div class="bs-sidebar__section">{{ $item['section'] }}</div>
            @elseif ($item['can'] === null || auth()->user()->can($item['can']))
                <a href="{{ route($item['route']) }}" class="bs-sidebar__link @if (request()->routeIs($item['match'])) active @endif"
                   @if (request()->routeIs($item['match'])) aria-current="page" @endif>
                    <i class="bi bi-{{ $item['icon'] }}" aria-hidden="true"></i><span>{{ $item['label'] }}</span>
                </a>
            @endif
        @endforeach
    </nav>
</aside>

<div class="bs-shell">
    <header class="bs-topbar">
        <button class="btn btn-icon d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#bs-sidebar" aria-controls="bs-sidebar" aria-label="Abrir menú">
            <i class="bi bi-list" aria-hidden="true"></i>
        </button>

        <div class="bs-topbar__company">
            @if ($companyCount > 1)
                <a href="{{ route('companies.select') }}" class="bs-topbar__company-name" title="Cambiar de empresa">
                    {{ $company->trade_name }} <i class="bi bi-chevron-expand small" aria-hidden="true"></i>
                </a>
            @else
                <span class="bs-topbar__company-name">{{ $company->trade_name }}</span>
            @endif
        </div>

        @if ($workBranches->count() > 1)
            <form method="POST" action="{{ route('branches.switch') }}" class="bs-topbar__branch">
                @csrf
                <label for="bs-branch-switch" class="visually-hidden">Sucursal de trabajo</label>
                <i class="bi bi-geo-alt" aria-hidden="true"></i>
                <select id="bs-branch-switch" name="branch" class="form-select form-select-sm" data-autosubmit>
                    @foreach ($workBranches as $b)
                        <option value="{{ $b->ulid }}" @selected($currentBranch?->id === $b->id)>{{ $b->code }} · {{ $b->name }}</option>
                    @endforeach
                </select>
            </form>
        @elseif ($currentBranch)
            <span class="bs-topbar__branch-static"><i class="bi bi-geo-alt" aria-hidden="true"></i> {{ $currentBranch->name }}</span>
        @endif

        <div class="dropdown ms-auto">
            <button class="btn bs-user-button dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <span class="bs-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
                <span class="d-none d-md-inline">{{ auth()->user()->name }}</span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><span class="dropdown-item-text small text-secondary">{{ auth()->user()->email }}</span></li>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item" href="{{ route('account.security') }}"><i class="bi bi-shield-check me-2" aria-hidden="true"></i>Seguridad y sesiones</a></li>
                @if ($companyCount > 1)
                    <li><a class="dropdown-item" href="{{ route('companies.select') }}"><i class="bi bi-arrow-left-right me-2" aria-hidden="true"></i>Cambiar de empresa</a></li>
                @endif
                <li><hr class="dropdown-divider"></li>
                <li>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="dropdown-item"><i class="bi bi-box-arrow-right me-2" aria-hidden="true"></i>Cerrar sesión</button>
                    </form>
                </li>
            </ul>
        </div>
    </header>

    <main id="contenido" class="bs-content" tabindex="-1">
        <x-flash />
        @yield('content')
    </main>
</div>
</body>
</html>
