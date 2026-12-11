<?php

namespace App\Services;

use App\Models\Company;
use App\Models\DocumentSeries;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Generates document numbers like INV-2026-27/0001 from each company's series settings.
 */
class NumberSeries
{
    /** The number the next document would get. Nothing is reserved. */
    public function preview(Company $company, string $type, CarbonInterface $date): string
    {
        [$series, $period] = $this->seriesAndPeriod($company, $type, $date);
        $last = (int) DB::table('document_counters')
            ->where(['company_id' => $company->id, 'type' => $type, 'period' => $period])
            ->value('last_number');

        return $this->format($series, $period, $last + 1);
    }

    /**
     * Reserve and return the next number. Call inside a transaction: the counter row is locked
     * so two people saving at once never get the same number. Numbers already taken (typed in
     * by hand) are skipped.
     *
     * @param  callable(string): bool  $taken
     */
    public function next(Company $company, string $type, CarbonInterface $date, callable $taken): string
    {
        [$series, $period] = $this->seriesAndPeriod($company, $type, $date);
        $key = ['company_id' => $company->id, 'type' => $type, 'period' => $period];

        DB::table('document_counters')->insertOrIgnore($key + ['last_number' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $last = (int) DB::table('document_counters')->where($key)->lockForUpdate()->value('last_number');

        do {
            $number = $this->format($series, $period, ++$last);
        } while ($taken($number));

        DB::table('document_counters')->where($key)->update(['last_number' => $last, 'updated_at' => now()]);

        return $number;
    }

    public function format(DocumentSeries $series, string $period, int $sequence): string
    {
        $padded = str_pad((string) $sequence, $series->padding, '0', STR_PAD_LEFT);

        return $series->prefix.($series->reset_yearly ? $period.'/' : '').$padded;
    }

    /** @return array{0: DocumentSeries, 1: string} */
    private function seriesAndPeriod(Company $company, string $type, CarbonInterface $date): array
    {
        $series = DocumentSeries::withoutGlobalScope('company')
            ->where('company_id', $company->id)
            ->where('type', $type)
            ->firstOrFail();

        return [$series, $series->reset_yearly ? $company->financialYear($date) : 'all'];
    }
}
