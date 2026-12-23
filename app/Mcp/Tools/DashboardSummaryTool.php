<?php

namespace App\Mcp\Tools;

use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('dashboard_summary')]
#[Description('Key figures for the business in INR: total receivables, overdue amount and count, sales and collections this month, and sales this financial year.')]
#[IsReadOnly]
class DashboardSummaryTool extends KhataFlowTool
{
    public function handle(Request $request): Response
    {
        $context = $this->context($request, 'dashboard.view');
        if ($context instanceof Response) {
            return $context;
        }
        [, $company] = $context;

        $today = today();
        $monthStart = $today->copy()->startOfMonth();
        $fyStart = $today->copy()->month($company->fy_start_month ?: 4)->startOfMonth();
        if ($fyStart->gt($today)) {
            $fyStart->subYear();
        }
        $issued = fn () => Invoice::whereNotIn('status', [Invoice::DRAFT, Invoice::VOID]);

        return Response::json([
            'company' => $company->name,
            'as_of' => $today->toDateString(),
            'financial_year' => $company->financialYear($today),
            'receivables' => (string) Invoice::unpaid()->sum('balance_due'),
            'overdue' => (string) Invoice::overdue()->sum('balance_due'),
            'overdue_count' => Invoice::overdue()->count(),
            'sales_this_month' => (string) $issued()->where('invoice_date', '>=', $monthStart)->sum('total'),
            'collected_this_month' => (string) Payment::where('payment_date', '>=', $monthStart)->sum('amount'),
            'sales_this_financial_year' => (string) $issued()->where('invoice_date', '>=', $fyStart)->sum('total'),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}