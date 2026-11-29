<?php

namespace App\Modules\Companies\Http\Controllers;

use App\Core\Tenancy\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Companies\Http\Requests\UpdateCompanyRequest;
use App\Modules\Companies\Services\CompanySettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CompanySettingsController extends Controller
{
    public function edit(CompanyContext $context): View
    {
        return view('companies.settings', [
            'company' => $context->company(),
            'timezones' => \DateTimeZone::listIdentifiers(\DateTimeZone::AMERICA),
        ]);
    }

    public function update(UpdateCompanyRequest $request, CompanySettingsService $service): RedirectResponse
    {
        $service->update($request->validated());

        return redirect()->route('company.edit')->with('status', 'Datos de la empresa actualizados.');
    }
}
