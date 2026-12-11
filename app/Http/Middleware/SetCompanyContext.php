<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs on every web request. Resolves the signed-in user's active company and
 * scopes Spatie roles and permissions to it. Does not redirect: see EnsureHasCompany.
 */
class SetCompanyContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user) {
            $company = $user->currentCompany;

            // Active company missing or user was removed from it: fall back to another of their companies.
            if (! $company || ! $user->belongsToCompany($company)) {
                $company = $user->companies()->orderBy('companies.id')->first();
                $user->forceFill(['current_company_id' => $company?->id])->save();
                $user->setRelation('currentCompany', $company);
            }

            if ($company) {
                $user->usePermissionsOf($company);
            }
        }

        return $next($request);
    }
}
