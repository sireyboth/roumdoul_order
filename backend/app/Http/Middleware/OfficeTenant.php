<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Models\User;
use App\Support\SecurityLog;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Back office API (/api/office/c/{company}/...): the signed-in person must be an active owner
 * or manager of that company (User::backOfficeCompanies). Sets the Tenant for this request
 * only, so every scope (TenantScope, BranchScope, MenuAccess, FeatureGate) works, and clears
 * it afterwards.
 */
class OfficeTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $slug = (string) $request->route('company');

        $company = $user instanceof User && $user->is_active
            ? $user->backOfficeCompanies()->where('slug', $slug)->first()
            : null;

        if (! $company instanceof Company) {
            SecurityLog::record(SecurityLog::ACCESS_DENIED, [
                'user_id' => $user instanceof User ? $user->id : null,
                'email' => $user instanceof User ? $user->email : null,
                'subject' => 'office:'.mb_substr($slug, 0, 100),
                'context' => ['reason' => 'not_member', 'path' => $request->path()],
            ]);

            return response()->json(['message' => 'You cannot open this restaurant\'s back office.', 'code' => 'no_access'], 403);
        }

        // The {company} parameter is only for finding the tenant; controllers never receive it.
        $request->route()->forgetParameter('company');

        Tenant::set($company);

        try {
            return $next($request);
        } finally {
            Tenant::set(null);
        }
    }
}
