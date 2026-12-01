<?php

namespace App\Modules\Companies\Http\Controllers;

use App\Core\Entitlements\EntitlementService;
use App\Core\Money\Dec;
use App\Core\Support\BusinessDate;
use App\Core\Tenancy\CompanyContext;
use App\Core\Tenancy\Models\Membership;
use App\Http\Controllers\Controller;
use App\Modules\Branches\Models\Branch;
use App\Modules\Branches\Models\PointOfSale;
use App\Modules\Reports\Services\ReportService;
use App\Modules\Sales\Models\Sale;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Inicio: cómo va el negocio de un vistazo (con permiso dashboard.view) y
 * el estado de la configuración y del plan. Solo datos reales.
 */
class HomeController extends Controller
{
    public function __invoke(Request $request, CompanyContext $context, EntitlementService $entitlements, ReportService $reports): View
    {
        $subscription = $entitlements->subscription();
        $subscription?->load('plan');
        $company = $context->company();

        $usage = [
            ['label' => 'Usuarios', 'icon' => 'people', 'used' => Membership::query()->where('status', Membership::STATUS_ACTIVE)->count(), 'limit' => $entitlements->limit('users.max')],
            ['label' => 'Sucursales', 'icon' => 'shop', 'used' => Branch::query()->where('status', Branch::ACTIVE)->count(), 'limit' => $entitlements->limit('branches.max')],
            ['label' => 'Puntos de venta', 'icon' => 'pc-display', 'used' => PointOfSale::query()->where('status', PointOfSale::ACTIVE)->count(), 'limit' => $entitlements->limit('points_of_sale.max')],
        ];

        $missingFiscal = array_values(array_filter([
            $company->legal_name === null ? 'razón social' : null,
            $company->nit === null ? 'NIT' : null,
            $company->nrc === null ? 'NRC' : null,
            $company->address_line === null ? 'dirección' : null,
        ]));

        $dashboard = null;

        if ($request->user()?->can('dashboard.view')) {
            $today = BusinessDate::now();
            $todayStr = $today->toDateString();
            $yesterday = $today->copy()->subDay()->toDateString();
            $monthStart = $today->copy()->startOfMonth()->toDateString();
            // Mismo tramo del mes anterior (del 1 al mismo día), para comparar períodos equivalentes.
            $prevStart = $today->copy()->subMonthNoOverflow()->startOfMonth()->toDateString();
            $prevEnd = $today->copy()->subMonthNoOverflow()->toDateString();
            $canSeeCosts = (bool) $request->user()->can('catalog.costs');

            $todaySummary = $reports->salesSummary($todayStr, $todayStr);
            $yesterdaySummary = $reports->salesSummary($yesterday, $yesterday);
            $month = $reports->salesSummary($monthStart, $todayStr);
            $prevMonth = $reports->salesSummary($prevStart, $prevEnd);

            $dashboard = [
                'today' => $todaySummary,
                'today_change' => $this->change($todaySummary['net'], $yesterdaySummary['net']),
                'month' => $month,
                'month_change' => $this->change($month['net'], $prevMonth['net']),
                'month_expenses' => $reports->expensesTotal($monthStart, $todayStr),
                'series' => $reports->salesByDay($today->copy()->subDays(13)->toDateString(), $todayStr),
                'series_from' => $today->copy()->subDays(13),
                'top' => $reports->topProducts($monthStart, $todayStr, null, 5),
                'low_stock' => $reports->lowStock(null, 6),
                'receivables' => $reports->receivablesSnapshot(),
                'payables' => $reports->payablesSnapshot(),
                'inventory' => $canSeeCosts ? $reports->inventoryValuation() : null,
                'recent' => Sale::query()
                    ->when($context->allowedBranchIds() !== null, fn ($q) => $q->whereIn('branch_id', $context->allowedBranchIds()))
                    ->latest('id')->limit(6)->get(),
                'branches' => $reports->byBranch($monthStart, $todayStr),
                'can_see_costs' => $canSeeCosts,
            ];
        }

        return view('home', [
            'company' => $company,
            'subscription' => $subscription,
            'operative' => $entitlements->isOperative(),
            'usage' => $usage,
            'missingFiscal' => $missingFiscal,
            'dashboard' => $dashboard,
        ]);
    }

    /** Variación porcentual; null si el período anterior fue cero (no se inventa un porcentaje). */
    private function change(string $current, string $previous): ?string
    {
        if (Dec::isZero($previous)) {
            return null;
        }

        return Dec::round(Dec::of($current)->minus($previous)->multipliedBy(100)->dividedBy($previous, 1, RoundingMode::HalfUp), 1);
    }
}
