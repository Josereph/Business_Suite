<?php

namespace App\Core\Tenancy\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Auth\AuthEventLogger;
use App\Core\Tenancy\CompanyContext;
use App\Core\Tenancy\MembershipDirectory;
use App\Core\Tenancy\Middleware\ResolveCompanyContext;
use App\Core\Tenancy\Models\Company;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Selección y cambio de empresa: solo hacia una membresía propia y activa;
 * se renueva la sesión y se audita (Fase 0 §5).
 */
class CompanySwitchController extends Controller
{
    public function __construct(private readonly MembershipDirectory $directory) {}

    public function select(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('companies.select', ['companies' => $this->directory->companiesFor($user)]);
    }

    public function switch(Request $request, CompanyContext $context, AuditLogger $audit, AuthEventLogger $events): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $request->validate(['company' => ['required', 'string', 'size:26']]);

        $company = Company::query()->where('ulid', (string) $request->input('company'))->first();
        $membership = $company !== null ? $this->directory->activeMembership($user, $company->id) : null;

        // Empresa inexistente o ajena: misma respuesta.
        abort_if($company === null || $membership === null || ! $company->isActive(), 404);

        $request->session()->regenerate();
        $request->session()->put(ResolveCompanyContext::SESSION_COMPANY, $company->id);
        $request->session()->forget(ResolveCompanyContext::SESSION_BRANCH);

        $context->runAs($company, $membership, fn () => $audit->record('company.switched_in', $company));
        $events->log(AuthEventLogger::COMPANY_SWITCHED, $user->id);

        return redirect()->route('dashboard');
    }
}
