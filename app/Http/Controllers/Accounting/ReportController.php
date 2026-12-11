<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Accounting\Concerns\ReportPeriod;
use App\Http\Controllers\Controller;
use App\Services\Reports;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller implements HasMiddleware
{
    use ReportPeriod;

    public function __construct(private Reports $reports) {}

    public static function middleware(): array
    {
        return [new Middleware('permission:reports.view')];
    }

    public function index(): Response
    {
        return Inertia::render('reports/index');
    }

    public function profitAndLoss(Request $request): Response
    {
        [$from, $to, $preset] = $this->period($request);

        return Inertia::render('reports/profit-and-loss', [
            'report' => $this->reports->profitAndLoss($request->user()->currentCompany, $from, $to),
            'period' => $this->periodProps($from, $to, $preset),
        ]);
    }

    public function balanceSheet(Request $request): Response
    {
        $asOf = $this->asOf($request);

        return Inertia::render('reports/balance-sheet', [
            'report' => $this->reports->balanceSheet($request->user()->currentCompany, $asOf),
            'asOf' => $asOf->toDateString(),
        ]);
    }

    public function trialBalance(Request $request): Response
    {
        $asOf = $this->asOf($request);

        return Inertia::render('reports/trial-balance', [
            'report' => $this->reports->trialBalance($request->user()->currentCompany, $asOf),
            'asOf' => $asOf->toDateString(),
        ]);
    }
}
