<?php

declare(strict_types=1);

namespace App\Modules\Security\Middleware;

use App\Modules\Company\Services\CompanyContext;
use App\Modules\Security\Services\PermissionResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePermission
{
    public function __construct(
        private readonly CompanyContext $companyContext,
        private readonly PermissionResolver $resolver,
    ) {
    }

    public function handle(Request $request, Closure $next, string $permissionCode): Response
    {
        $user = $request->user();
        $company = $this->companyContext->current();

        if (! $user || ! $company) {
            abort(403, 'Active company context required.');
        }

        if (! $this->resolver->can($user, $company, $permissionCode)) {
            abort(403, "You do not have permission [{$permissionCode}] in {$company->name}.");
        }

        return $next($request);
    }
}
