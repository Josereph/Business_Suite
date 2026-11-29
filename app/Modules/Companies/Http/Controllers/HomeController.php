<?php

namespace App\Modules\Companies\Http\Controllers;

use App\Core\Entitlements\EntitlementService;
use App\Core\Tenancy\CompanyContext;
use App\Core\Tenancy\Models\Membership;
use App\Http\Controllers\Controller;
use App\Modules\Branches\Models\Branch;
use App\Modules\Branches\Models\PointOfSale;
use Illuminate\View\View;

/**
 * Inicio de la empresa: estado real de la configuración y del plan.
 * El dashboard comercial (ventas, inventario, cuentas) llega con la Entrega F.
 */
class HomeController extends Controller
{
    public function __invoke(CompanyContext $context, EntitlementService $entitlements): View
    {
        $subscription = $entitlements->subscription();
        $subscription?->load('plan');

        $usage = [
            ['label' => 'Usuarios', 'icon' => 'people', 'used' => Membership::query()->where('status', Membership::STATUS_ACTIVE)->count(), 'limit' => $entitlements->limit('users.max')],
            ['label' => 'Sucursales', 'icon' => 'shop', 'used' => Branch::query()->where('status', Branch::ACTIVE)->count(), 'limit' => $entitlements->limit('branches.max')],
            ['label' => 'Puntos de venta', 'icon' => 'pc-display', 'used' => PointOfSale::query()->where('status', PointOfSale::ACTIVE)->count(), 'limit' => $entitlements->limit('points_of_sale.max')],
        ];

        $company = $context->company();
        $missingFiscal = array_values(array_filter([
            $company->legal_name === null ? 'razón social' : null,
            $company->nit === null ? 'NIT' : null,
            $company->nrc === null ? 'NRC' : null,
            $company->address_line === null ? 'dirección' : null,
        ]));

        return view('home', [
            'company' => $company,
            'subscription' => $subscription,
            'operative' => $entitlements->isOperative(),
            'usage' => $usage,
            'missingFiscal' => $missingFiscal,
        ]);
    }
}
