<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Accounting\Concerns\ReportPeriod;
use App\Http\Controllers\Controller;
use App\Services\GstReports;
use App\Services\Reports;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    /** GSTR-1 and GSTR-3B figures for a month (or any period). ?export=<section> downloads a CSV. */
    public function gst(Request $request, GstReports $gst): Response|StreamedResponse
    {
        [$from, $to, $preset] = $this->period($request, 'last_month');
        $company = $request->user()->currentCompany;
        $gstr1 = $gst->gstr1($company, $from, $to);

        $sections = ['b2b', 'b2cl', 'b2cs', 'exports', 'creditNotes', 'hsn'];
        if (in_array($export = $request->query('export'), $sections, true)) {
            return $this->csv($gstr1[$export], "gstr1-{$export}-{$from->format('Y-m')}.csv");
        }

        return Inertia::render('reports/gst', [
            'gstr1' => $gstr1,
            'gstr3b' => $gst->gstr3b($company, $from, $to),
            'period' => $this->periodProps($from, $to, $preset),
            'gstin' => $company->gstin,
            'b2clLimit' => GstReports::B2CL_LIMIT,
        ]);
    }

    public function ageing(Request $request, GstReports $gst, string $kind): Response
    {
        abort_unless(in_array($kind, ['receivables', 'payables'], true), 404);
        $asOf = $this->asOf($request);

        return Inertia::render('reports/ageing', [
            'kind' => $kind,
            'report' => $gst->ageing($request->user()->currentCompany, $kind, $asOf),
            'asOf' => $asOf->toDateString(),
        ]);
    }

    private function csv(array $rows, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            if ($rows !== []) {
                $columns = array_keys(array_filter($rows[0], fn ($v, $k) => ! is_bool($v) && $k !== 'id', ARRAY_FILTER_USE_BOTH));
                fputcsv($out, array_map(fn ($c) => ucwords(str_replace('_', ' ', $c)), $columns));
                foreach ($rows as $row) {
                    // Guard against spreadsheet formula injection from names typed by users.
                    fputcsv($out, array_map(function ($c) use ($row) {
                        $value = (string) ($row[$c] ?? '');

                        return is_numeric($value) ? $value : preg_replace('/^([=+\-@])/', "'$1", $value);
                    }, $columns));
                }
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
