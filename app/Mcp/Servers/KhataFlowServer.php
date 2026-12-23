<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\CreateDraftInvoiceTool;
use App\Mcp\Tools\DashboardSummaryTool;
use App\Mcp\Tools\GstSummaryTool;
use App\Mcp\Tools\ListCustomersTool;
use App\Mcp\Tools\OutstandingInvoicesTool;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('KhataFlow')]
#[Version('1.0.0')]
#[Instructions('KhataFlow is a GST accounting app for an Indian business. Amounts are in rupees (INR). Dates are YYYY-MM-DD. The financial year runs April to March. Use the tools to answer questions about customers, invoices, receivables and GST. create_draft_invoice only makes drafts: tell the user to review and send it in KhataFlow.')]
class KhataFlowServer extends Server
{
    protected array $tools = [
        DashboardSummaryTool::class,
        ListCustomersTool::class,
        OutstandingInvoicesTool::class,
        GstSummaryTool::class,
        // CreateDraftInvoiceTool::class,  // turn on in step 8
    ];

    /**
     * Runs once when the server starts. A local (stdio) server has no login,
     * so sign in the user named in MCP_USER_EMAIL. A web server already has
     * a user from its auth middleware, so this does nothing there.
     */
    protected function boot(): void
    {
        if (Auth::check()) {
            return;
        }

        $email = config('khataflow.mcp.user_email');
        $user = $email ? User::where('email', $email)->first() : null;

        if ($user) {
            Auth::setUser($user);
        }
    }
}