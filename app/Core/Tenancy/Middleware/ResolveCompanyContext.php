<?php

namespace App\Core\Tenancy\Middleware;

use App\Core\Tenancy\CompanyContext;
use App\Core\Tenancy\MembershipDirectory;
use App\Core\Tenancy\Models\Company;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Establece el contexto de empresa desde la sesión y una membresía activa
 * verificada en CADA solicitud (Fase 0, sección 5). Nunca acepta un
 * company_id del navegador. Si la membresía se suspende, el acceso se corta
 * en la siguiente solicitud aunque la sesión siga abierta.
 */
class ResolveCompanyContext
{
    public const SESSION_COMPANY = 'current_company_id';

    public const SESSION_BRANCH = 'current_branch_id';

    public function __construct(
        private readonly CompanyContext $context,
        private readonly MembershipDirectory $directory,
    ) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->isActive()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();

            return redirect()->route('login')->withErrors(['email' => 'Tu cuenta está desactivada.']);
        }

        $companyId = $request->session()->get(self::SESSION_COMPANY);
        $membership = is_int($companyId) ? $this->directory->activeMembership($user, $companyId) : null;
        $company = $membership !== null ? Company::query()->find($membership->company_id) : null;

        if ($membership === null || $company === null || ! $company->isActive()) {
            $request->session()->forget([self::SESSION_COMPANY, self::SESSION_BRANCH]);
            $memberships = $this->directory->activeFor($user);

            if ($memberships->count() === 1) {
                $membership = $memberships->first();
                $company = Company::query()->find($membership?->company_id);
                $request->session()->put(self::SESSION_COMPANY, $company?->id);
            } else {
                return redirect()->route('companies.select');
            }
        }

        if ($membership === null || $company === null) {
            return redirect()->route('companies.select');
        }

        $this->context->set($company, $membership);

        $allowed = $membership->all_branches
            ? null
            : DB::table('membership_branches')
                ->join('branches', 'branches.id', '=', 'membership_branches.branch_id')
                ->where('membership_branches.company_id', $company->id)
                ->where('membership_branches.membership_id', $membership->id)
                ->where('branches.status', 'active')
                ->pluck('branches.id')->map(fn ($id) => (int) $id)->all();

        $current = $request->session()->get(self::SESSION_BRANCH);
        $current = is_int($current) && ($allowed === null || in_array($current, $allowed, true)) && $this->branchIsActive($company->id, $current)
            ? $current
            : $this->defaultBranch($company->id, $allowed);
        $request->session()->put(self::SESSION_BRANCH, $current);

        $this->context->setBranchAccess($allowed, $current);

        try {
            return $next($request);
        } finally {
            // Evita que el contexto sobreviva a la solicitud (servidores persistentes, pruebas).
            $this->context->clear();
        }
    }

    private function branchIsActive(int $companyId, int $branchId): bool
    {
        return DB::table('branches')->where('company_id', $companyId)->where('id', $branchId)->where('status', 'active')->exists();
    }

    /** @param list<int>|null $allowed */
    private function defaultBranch(int $companyId, ?array $allowed): ?int
    {
        $query = DB::table('branches')->where('company_id', $companyId)->where('status', 'active')->orderBy('id');

        if ($allowed !== null) {
            $query->whereIn('id', $allowed);
        }

        $id = $query->value('id');

        return $id !== null ? (int) $id : null;
    }
}
