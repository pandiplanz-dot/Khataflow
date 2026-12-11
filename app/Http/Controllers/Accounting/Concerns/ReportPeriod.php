<?php

namespace App\Http\Controllers\Accounting\Concerns;

use App\Services\Reports;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Reads the date range a report covers: a named preset (this month, this financial year…)
 * or a custom from/to. Defaults to the current financial year to date.
 */
trait ReportPeriod
{
    public const PRESETS = [
        'this_month' => 'This month',
        'last_month' => 'Last month',
        'this_quarter' => 'This quarter',
        'this_fy' => 'This financial year',
        'last_fy' => 'Last financial year',
        'custom' => 'Custom',
    ];

    /** @return array{0: Carbon, 1: Carbon, 2: string} */
    protected function period(Request $request, string $default = 'this_fy'): array
    {
        $preset = array_key_exists($request->query('preset'), self::PRESETS) ? $request->query('preset') : $default;
        $company = $request->user()->currentCompany;
        $fyStart = app(Reports::class)->financialYearStart($company, today());

        [$from, $to] = match ($preset) {
            'this_month' => [today()->startOfMonth(), today()->endOfMonth()],
            'last_month' => [today()->subMonthNoOverflow()->startOfMonth(), today()->subMonthNoOverflow()->endOfMonth()],
            'this_quarter' => [today()->firstOfQuarter(), today()->lastOfQuarter()],
            'last_fy' => [$fyStart->copy()->subYear(), $fyStart->copy()->subDay()],
            'custom' => [
                $this->dateParam($request, 'from') ?? $fyStart->copy(),
                $this->dateParam($request, 'to') ?? today(),
            ],
            default => [$fyStart->copy(), $fyStart->copy()->addYear()->subDay()],
        };

        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        return [$from->startOfDay(), $to->startOfDay(), $preset];
    }

    /** For "as of" reports (balance sheet, trial balance): a single date, today by default. */
    protected function asOf(Request $request): Carbon
    {
        return $this->dateParam($request, 'as_of') ?? today();
    }

    protected function periodProps(Carbon $from, Carbon $to, string $preset): array
    {
        return ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'preset' => $preset, 'presets' => self::PRESETS];
    }

    private function dateParam(Request $request, string $key): ?Carbon
    {
        $value = $request->query($key);
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }
    }
}
