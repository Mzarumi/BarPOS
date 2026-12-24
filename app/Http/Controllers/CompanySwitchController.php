<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Modules\Company\Models\Company;
use App\Modules\Company\Services\CompanyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CompanySwitchController extends Controller
{
    public function __invoke(Request $request, Company $company, CompanyContext $companyContext): RedirectResponse
    {
        $user = $request->user();
        $currentCompany = $companyContext->current();

        if (! $currentCompany || ! $user->hasPermission('company.switch', $currentCompany)) {
            abort(403, 'You do not have permission to switch companies.');
        }

        $belongsToCompany = $user->companies()
            ->wherePivot('is_active', true)
            ->where('companies.id', $company->id)
            ->where('companies.is_active', true)
            ->exists();

        if (! $belongsToCompany) {
            abort(403, 'You do not have access to this company.');
        }

        $request->session()->put('active_company_id', $company->id);
        $companyContext->set($company);

        return back()->with('status', "Switched active company to {$company->name} ({$company->code}).");
    }
}
