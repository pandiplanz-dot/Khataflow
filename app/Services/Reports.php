<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Company;
use App\Models\JournalEntry;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Financial statements built from the journal. Everything is summed in SQL per account,
 * then worked in paise, so totals always tie out.
 */
class Reports
{
    /** Net movement per account id between two dates (either may be open): [debit paise, credit paise]. */
    public function movements(Company $company, ?CarbonInterface $from, ?CarbonInterface $to): Collection
    {
        return DB::table('journal_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('l.company_id', $company->id)
            ->when($from, fn ($q) => $q->where('e.entry_date', '>=', $from->toDateString()))
            ->when($to, fn ($q) => $q->where('e.entry_date', '<=', $to->toDateString()))
            ->groupBy('l.account_id')
            ->selectRaw('l.account_id, SUM(l.debit) as debit, SUM(l.credit) as credit')
            ->get()
            ->mapWithKeys(fn ($r) => [$r->account_id => [Ledger::paise($r->debit), Ledger::paise($r->credit)]]);
    }

    private function accounts(Company $company): Collection
    {
        return Account::ofCompany($company->id)->orderBy('code')->orderBy('name')->get();
    }

    /** Balance in the account's normal direction (positive = normal), in paise. */
    private static function natural(Account $account, array $movement): int
    {
        [$debit, $credit] = $movement;

        return $account->isDebitNormal() ? $debit - $credit : $credit - $debit;
    }

    public function trialBalance(Company $company, CarbonInterface $asOf): array
    {
        $moves = $this->movements($company, null, $asOf);
        $rows = [];
        $totalDebit = $totalCredit = 0;

        foreach ($this->accounts($company) as $account) {
            [$debit, $credit] = $moves[$account->id] ?? [0, 0];
            $net = $debit - $credit;
            if ($net === 0) {
                continue;
            }
            $rows[] = $this->accountRow($account) + [
                'debit' => $net > 0 ? Ledger::rupees($net) : null,
                'credit' => $net < 0 ? Ledger::rupees(-$net) : null,
            ];
            $net > 0 ? $totalDebit += $net : $totalCredit -= $net;
        }

        return [
            'rows' => $rows,
            'totals' => ['debit' => Ledger::rupees($totalDebit), 'credit' => Ledger::rupees($totalCredit)],
            'balanced' => $totalDebit === $totalCredit,
        ];
    }

    public function profitAndLoss(Company $company, CarbonInterface $from, CarbonInterface $to): array
    {
        $moves = $this->movements($company, $from, $to);
        $sections = $this->sections($company, $moves, ['income', 'expense']);
        $sum = fn (string $subType) => $sections[$subType]['total_paise'] ?? 0;

        $grossProfit = $sum('income') - $sum('cost_of_sales');
        $operatingProfit = $grossProfit - $sum('expense');
        $netProfit = $operatingProfit + $sum('other_income') - $sum('other_expense');

        return [
            'sections' => array_map(fn ($s) => array_diff_key($s, ['total_paise' => 1]), $sections),
            'grossProfit' => Ledger::rupees($grossProfit),
            'operatingProfit' => Ledger::rupees($operatingProfit),
            'netProfit' => Ledger::rupees($netProfit),
        ];
    }

    public function netProfitPaise(Company $company, ?CarbonInterface $from, CarbonInterface $to): int
    {
        $moves = $this->movements($company, $from, $to);
        $net = 0;
        foreach ($this->accounts($company) as $account) {
            if (in_array($account->type, ['income', 'expense'], true)) {
                [$debit, $credit] = $moves[$account->id] ?? [0, 0];
                $net += $credit - $debit;
            }
        }

        return $net;
    }

    /**
     * Assets = Liabilities + Equity. Income and expenses are not closed into equity with
     * journal entries; instead profit for the current financial year and for earlier years
     * are worked out and shown under Equity.
     */
    public function balanceSheet(Company $company, CarbonInterface $asOf): array
    {
        $moves = $this->movements($company, null, $asOf);
        $sections = $this->sections($company, $moves, ['asset', 'liability', 'equity']);

        $fyStart = $this->financialYearStart($company, $asOf);
        $currentProfit = $this->netProfitPaise($company, $fyStart, $asOf);
        $earlierProfit = $this->netProfitPaise($company, null, $fyStart->copy()->subDay());

        $equity = $sections['equity'] ?? ['label' => 'Equity', 'type' => 'equity', 'accounts' => [], 'total_paise' => 0];
        foreach ([['Profit from earlier years', $earlierProfit], ['Profit for the current year', $currentProfit]] as [$label, $paise]) {
            if ($paise !== 0) {
                $equity['accounts'][] = ['id' => null, 'code' => null, 'name' => $label, 'balance' => Ledger::rupees($paise)];
                $equity['total_paise'] += $paise;
            }
        }
        $equity['total'] = Ledger::rupees($equity['total_paise']);
        $sections['equity'] = $equity;

        $total = fn (string $type) => collect($sections)->where('type', $type)->sum('total_paise');
        $assets = $total('asset');
        $liabilitiesAndEquity = $total('liability') + $total('equity');

        return [
            'sections' => array_map(fn ($s) => array_diff_key($s, ['total_paise' => 1]), $sections),
            'totalAssets' => Ledger::rupees($assets),
            'totalLiabilities' => Ledger::rupees($total('liability')),
            'totalEquity' => Ledger::rupees($total('equity')),
            'totalLiabilitiesAndEquity' => Ledger::rupees($liabilitiesAndEquity),
            'balanced' => $assets === $liabilitiesAndEquity,
        ];
    }

    /** Every posting to one account in a period, with the running balance. */
    public function accountLedger(Account $account, CarbonInterface $from, CarbonInterface $to): array
    {
        $company = $account->company;
        [$debitBefore, $creditBefore] = $this->movements($company, null, $from->copy()->subDay())[$account->id] ?? [0, 0];
        $running = $account->isDebitNormal() ? $debitBefore - $creditBefore : $creditBefore - $debitBefore;
        $opening = $running;

        $lines = DB::table('journal_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->leftJoin('contacts as c', 'c.id', '=', 'l.contact_id')
            ->where('l.account_id', $account->id)
            ->whereBetween('e.entry_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('e.entry_date')->orderBy('e.id')->orderBy('l.id')
            ->get(['l.id', 'l.debit', 'l.credit', 'l.description', 'e.id as entry_id', 'e.entry_date', 'e.journal_number', 'e.source_type', 'e.source_id', 'e.narration', 'c.display_name as contact']);

        $debitTotal = $creditTotal = 0;
        $rows = $lines->map(function ($l) use ($account, &$running, &$debitTotal, &$creditTotal) {
            $debit = Ledger::paise($l->debit);
            $credit = Ledger::paise($l->credit);
            $debitTotal += $debit;
            $creditTotal += $credit;
            $running += $account->isDebitNormal() ? $debit - $credit : $credit - $debit;

            return [
                'id' => $l->id,
                'date' => $l->entry_date,
                'narration' => $l->description ?: $l->narration,
                'contact' => $l->contact,
                'source' => self::sourceLink($l->source_type, $l->source_id, $l->entry_id, $l->journal_number),
                'debit' => $debit ? Ledger::rupees($debit) : null,
                'credit' => $credit ? Ledger::rupees($credit) : null,
                'balance' => Ledger::rupees($running),
            ];
        });

        return [
            'opening' => Ledger::rupees($opening),
            'rows' => $rows,
            'totals' => ['debit' => Ledger::rupees($debitTotal), 'credit' => Ledger::rupees($creditTotal)],
            'closing' => Ledger::rupees($running),
        ];
    }

    /** Where a journal line came from, as a route name and id the UI can link to. */
    public static function sourceLink(?string $type, ?int $id, int $entryId, ?string $journalNumber): array
    {
        return match ($type) {
            'invoice' => ['label' => 'Invoice', 'route' => 'invoices.show', 'id' => $id],
            'credit_note' => ['label' => 'Credit note', 'route' => 'credit-notes.show', 'id' => $id],
            'payment' => ['label' => 'Payment received', 'route' => 'payments.index', 'id' => null],
            'bill' => ['label' => 'Bill', 'route' => 'bills.show', 'id' => $id],
            'vendor_payment' => ['label' => 'Payment made', 'route' => 'vendor-payments.index', 'id' => null],
            'expense' => ['label' => 'Expense', 'route' => 'expenses.edit', 'id' => $id],
            default => ['label' => 'Journal '.$journalNumber, 'route' => 'journals.show', 'id' => $entryId],
        };
    }

    public function financialYearStart(Company $company, CarbonInterface $date): Carbon
    {
        $month = (int) ($company->fy_start_month ?: 4);
        $start = Carbon::create($date->year, $month, 1)->startOfDay();

        return $start->gt($date) ? $start->subYear() : $start;
    }

    /**
     * Group accounts of the given types into sections by sub-type, with balances in each
     * account's normal direction. Accounts with no balance are left out.
     */
    private function sections(Company $company, Collection $moves, array $types): array
    {
        $sections = [];
        foreach ($types as $type) {
            foreach (config("khataflow.account_types.{$type}.sub_types") as $subType => $label) {
                $sections[$subType] = ['label' => $label, 'type' => $type, 'accounts' => [], 'total_paise' => 0];
            }
        }

        foreach ($this->accounts($company) as $account) {
            if (! isset($sections[$account->sub_type]) || ! isset($moves[$account->id])) {
                continue;
            }
            $balance = self::natural($account, $moves[$account->id]);
            if ($balance === 0) {
                continue;
            }
            $sections[$account->sub_type]['accounts'][] = $this->accountRow($account) + ['balance' => Ledger::rupees($balance)];
            $sections[$account->sub_type]['total_paise'] += $balance;
        }

        foreach ($sections as $key => $section) {
            if ($section['accounts'] === [] && $section['type'] !== 'equity') {
                unset($sections[$key]);

                continue;
            }
            $sections[$key]['total'] = Ledger::rupees($section['total_paise']);
        }

        return $sections;
    }

    private function accountRow(Account $account): array
    {
        return ['id' => $account->id, 'code' => $account->code, 'name' => $account->name, 'type' => $account->type];
    }

    /** Count of journal entries, for empty states. */
    public function hasEntries(Company $company): bool
    {
        return JournalEntry::withoutGlobalScope('company')->where('company_id', $company->id)->exists();
    }
}
