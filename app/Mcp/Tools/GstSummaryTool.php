<?php

namespace App\Mcp\Tools;

use App\Services\GstReports;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Carbon;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('gst_summary')]
#[Description('GSTR-3B style GST summary for a date range: output tax, input tax credit and tax payable per head (IGST, CGST, SGST), in INR. Dates are YYYY-MM-DD; at most one year.')]
#[IsReadOnly]
class GstSummaryTool extends KhataFlowTool
{
    public function handle(Request $request): Response
    {
        $context = $this->context($request, 'reports.view');
        if ($context instanceof Response) {
            return $context;
        }
        [, $company] = $context;

        $input = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $from = Carbon::parse($input['from']);
        $to = Carbon::parse($input['to']);

        if ($from->diffInDays($to) > 366) {
            return Response::error('Choose a range of one year or less.');
        }

        $report = app(GstReports::class)->gstr3b($company, $from, $to);

        return Response::json([
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'tax' => $report['tax'],
            'total_payable' => $report['totalPayable'],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'from' => $schema->string()->format('date')->required()->description('Start date, YYYY-MM-DD.'),
            'to' => $schema->string()->format('date')->required()->description('End date, YYYY-MM-DD.'),
        ];
    }
}