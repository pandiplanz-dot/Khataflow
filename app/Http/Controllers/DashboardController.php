<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\GstReports;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Receivables, sales and collections of the current company, worked out live from invoices and payments.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, GstReports $gst): Response
    {
        if (! $request->user()->can('dashboard.view')) {
            return Inertia::render('dashboard', ['stats' => null]);
        }

        $company = $request->user()->currentCompany;
        $today = today();
        $monthStart = $today->copy()->startOfMonth();
        $issued = fn () => Invoice::whereNotIn('status', [Invoice::DRAFT, Invoice::VOID]);

        // Last six months, oldest first, including months with no activity.
        $months = collect(range(5, 0))->map(fn ($back) => $monthStart->copy()->subMonthsNoOverflow($back));
        $from = $months->first()->toDateString();
        $sales = $issued()->where('invoice_date', '>=', $from)
            ->selectRaw("DATE_FORMAT(invoice_date, '%Y-%m') as ym, SUM(total) as amount")->groupBy('ym')->pluck('amount', 'ym');
        $collected = Payment::where('payment_date', '>=', $from)
            ->selectRaw("DATE_FORMAT(payment_date, '%Y-%m') as ym, SUM(amount) as amount")->groupBy('ym')->pluck('amount', 'ym');

        // Unpaid balances by how many days past due they are.
        $aging = Invoice::unpaid()->selectRaw('
            SUM(CASE WHEN due_date >= ? THEN balance_due ELSE 0 END) as current_due,
            SUM(CASE WHEN DATEDIFF(?, due_date) BETWEEN 1 AND 15 THEN balance_due ELSE 0 END) as d1_15,
            SUM(CASE WHEN DATEDIFF(?, due_date) BETWEEN 16 AND 30 THEN balance_due ELSE 0 END) as d16_30,
            SUM(CASE WHEN DATEDIFF(?, due_date) BETWEEN 31 AND 45 THEN balance_due ELSE 0 END) as d31_45,
            SUM(CASE WHEN DATEDIFF(?, due_date) > 45 THEN balance_due ELSE 0 END) as d45_plus
        ', array_fill(0, 5, $today->toDateString()))->first();

        $fyStart = $today->copy()->month($company->fy_start_month ?: 4)->startOfMonth();
        if ($fyStart->gt($today)) {
            $fyStart->subYear();
        }

        // "By this day last month", so a part-finished month is compared with the same part of the last one.
        $lastMonth = [$monthStart->copy()->subMonthNoOverflow()->toDateString(), $today->copy()->subMonthNoOverflow()->toDateString()];
        $spent = fn (array $between) => number_format(
            (float) Bill::whereBetween('bill_date', $between)->sum('total') + (float) Expense::whereBetween('expense_date', $between)->sum('total'),
            2, '.', '',
        );

        $soon = $today->copy()->addDays(7)->toDateString();
        $payable = Bill::unpaid()->selectRaw('
            SUM(CASE WHEN due_date < ? THEN balance_due ELSE 0 END) as late,
            SUM(CASE WHEN due_date BETWEEN ? AND ? THEN balance_due ELSE 0 END) as soon,
            SUM(CASE WHEN due_date > ? THEN balance_due ELSE 0 END) as later
        ', [$today->toDateString(), $today->toDateString(), $soon, $soon])->first();

        $user = $request->user();
        $drafts = Invoice::where('status', Invoice::DRAFT);

        return Inertia::render('dashboard', [
            'stats' => [
                'today' => $today->toDateString(),
                'lastMonth' => [
                    'until' => $lastMonth[1],
                    'sales' => (string) $issued()->whereBetween('invoice_date', $lastMonth)->sum('total'),
                    'collected' => (string) Payment::whereBetween('payment_date', $lastMonth)->sum('amount'),
                    'spent' => $spent($lastMonth),
                ],
                'gstThisMonth' => $user->can('reports.view') ? $gst->gstr3b($company, $monthStart, $today)['totalPayable'] : null,
                'payableAging' => [
                    ['label' => 'Due after 7 days', 'amount' => (float) $payable->later],
                    ['label' => 'Due within 7 days', 'amount' => (float) $payable->soon],
                    ['label' => 'Overdue', 'amount' => (float) $payable->late],
                ],
                'todo' => [
                    'overdueInvoices' => Invoice::overdue()->orderBy('due_date')->orderBy('id')->limit(4)
                        ->get(['id', 'invoice_number', 'customer_name', 'due_date', 'balance_due', 'status'])
                        ->map(fn (Invoice $i) => [
                            'id' => $i->id,
                            'invoice_number' => $i->invoice_number,
                            'customer_name' => $i->customer_name,
                            'balance_due' => (string) $i->balance_due,
                            'days_late' => (int) $i->due_date->diffInDays($today),
                        ]),
                    'drafts' => ['count' => $drafts->count(), 'total' => (string) $drafts->sum('total')],
                    'billsDue' => $user->can('bills.view')
                        ? Bill::unpaid()->whereDate('due_date', '<=', $soon)->orderBy('due_date')->orderBy('id')->limit(3)
                            ->get(['id', 'bill_number', 'vendor_name', 'due_date', 'balance_due', 'status'])
                            ->map(fn (Bill $b) => [
                                'id' => $b->id,
                                'bill_number' => $b->bill_number,
                                'vendor_name' => $b->vendor_name,
                                'balance_due' => (string) $b->balance_due,
                                'days_left' => (int) $today->diffInDays($b->due_date, false),
                            ])
                        : [],
                ],
                'receivables' => (string) Invoice::unpaid()->sum('balance_due'),
                'overdue' => (string) Invoice::overdue()->sum('balance_due'),
                'overdueCount' => Invoice::overdue()->count(),
                'salesThisMonth' => (string) $issued()->where('invoice_date', '>=', $monthStart)->sum('total'),
                'collectedThisMonth' => (string) Payment::where('payment_date', '>=', $monthStart)->sum('amount'),
                'salesThisYear' => (string) $issued()->where('invoice_date', '>=', $fyStart)->sum('total'),
                'financialYear' => $company->financialYear($today),
                'payables' => (string) Bill::unpaid()->sum('balance_due'),
                'payablesOverdue' => (string) Bill::overdue()->sum('balance_due'),
                'spentThisMonth' => number_format(
                    (float) Bill::where('bill_date', '>=', $monthStart)->sum('total') + (float) Expense::where('expense_date', '>=', $monthStart)->sum('total'),
                    2, '.', '',
                ),
                'monthly' => $months->map(fn ($m) => [
                    'month' => $m->format('M Y'),
                    'sales' => (float) ($sales[$m->format('Y-m')] ?? 0),
                    'collected' => (float) ($collected[$m->format('Y-m')] ?? 0),
                ])->values(),
                'aging' => [
                    ['label' => 'Not yet due', 'amount' => (float) $aging->current_due],
                    ['label' => '1–15 days', 'amount' => (float) $aging->d1_15],
                    ['label' => '16–30 days', 'amount' => (float) $aging->d16_30],
                    ['label' => '31–45 days', 'amount' => (float) $aging->d31_45],
                    ['label' => 'Over 45 days', 'amount' => (float) $aging->d45_plus],
                ],
                'topCustomers' => Invoice::unpaid()
                    ->select('contact_id', DB::raw('MAX(customer_name) as name'), DB::raw('SUM(balance_due) as balance'), DB::raw('COUNT(*) as invoices'))
                    ->groupBy('contact_id')->orderByDesc('balance')->limit(5)->get()
                    ->map(fn ($r) => ['contact_id' => $r->contact_id, 'name' => $r->name, 'balance' => (string) $r->balance, 'invoices' => (int) $r->invoices]),
                'recentInvoices' => Invoice::orderByDesc('invoice_date')->orderByDesc('id')->limit(5)
                    ->get(['id', 'invoice_number', 'invoice_date', 'due_date', 'customer_name', 'total', 'balance_due', 'status']),
            ],
        ]);
    }
}
