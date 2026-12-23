<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\User;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

/**
 * Base for every KhataFlow tool: resolves the signed-in user and company
 * and checks one permission, the same way the web app does.
 */
abstract class KhataFlowTool extends Tool
{
    /**
     * @return array{0: User, 1: Company}|Response  the context, or an error to return
     */
    protected function context(Request $request, string $permission): array|Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return Response::error('Not signed in. Set MCP_USER_EMAIL to a KhataFlow user.');
        }

        $company = $user->currentCompany;

        if (! $company || ! $user->belongsToCompany($company)) {
            return Response::error('This user has no active company in KhataFlow.');
        }

        $user->usePermissionsOf($company);

        if (! $user->can($permission)) {
            return Response::error("Your KhataFlow role does not allow this ({$permission}).");
        }

        return [$user, $company];
    }
}