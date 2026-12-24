<?php

declare(strict_types=1);

namespace App\Modules\Company\Middleware;

use App\Modules\Company\Models\Company;
use App\Modules\Company\Services\CompanyContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveCompanyContext
{
    public function __construct(private readonly CompanyContext $companyContext)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $company = null;

        if ($user) {
            $sessionCompanyId = $request->session()->get('active_company_id');

            if ($sessionCompanyId) {
                $company = $user->companies()
                    ->wherePivot('is_active', true)
                    ->where('companies.id', $sessionCompanyId)
                    ->where('companies.is_active', true)
                    ->first();
            }

            if (! $company) {
                $company = $user->companies()
                    ->wherePivot('is_active', true)
                    ->where('companies.is_active', true)
                    ->orderByDesc('company_user.is_default')
                    ->orderBy('companies.id')
                    ->first();
            }

            if ($company) {
                $request->session()->put('active_company_id', $company->id);
            } elseif (! $request->is('login', 'logout', 'forgot-password', 'reset-password', 'reset-password/*', 'up') && ! $request->routeIs('login', 'logout', 'password.*')) {
                abort(403, 'Your account or assigned company is currently suspended or inactive.');
            }
        } else {
            $company = Company::query()->where('code', 'CRONUS')->first();
        }

        $this->companyContext->set($company);

        return $next($request);
    }
}
