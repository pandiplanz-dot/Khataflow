<?php

namespace App\Services;

use App\Models\Account;
use App\Models\BankStatementLine;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Matches bank statement lines with the journal lines posted to the same bank account.
 *
 * Money in on the statement (positive) matches a debit to the bank account in the books;
 * money out matches a credit. Amounts must be equal; suggestions are limited to entries
 * dated within a week of the bank's date.
 */
class Reconciler
{
    public const DAYS_WINDOW = 7;

    /** Journal lines on the account that no statement line has claimed yet. */
    public function openBookLines(Account $account): Collection
    {
        return DB::table('journal_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->leftJoin('bank_statement_lines as b', 'b.journal_line_id', '=', 'l.id')
            ->leftJoin('contacts as c', 'c.id', '=', 'l.contact_id')
            ->where('l.account_id', $account->id)
            ->whereNull('b.id')
            ->orderBy('e.entry_date')->orderBy('l.id')
            ->get(['l.id', 'l.debit', 'l.credit', 'e.id as entry_id', 'e.entry_date', 'e.narration', 'e.source_type', 'e.source_id', 'e.journal_number', 'c.display_name as contact'])
            ->map(fn ($l) => [
                'id' => $l->id,
                'date' => $l->entry_date,
                'narration' => $l->narration,
                'contact' => $l->contact,
                // Signed like the statement: + money in, − money out.
                'amount' => Ledger::rupees(Ledger::paise($l->debit) - Ledger::paise($l->credit)),
                'source' => Reports::sourceLink($l->source_type, $l->source_id, $l->entry_id, $l->journal_number),
            ]);
    }

    /**
     * For each open statement line, the open book lines with the same amount within the
     * date window, nearest date first.
     *
     * @return array<int, list<int>> statement line id => book line ids
     */
    public function suggestions(Collection $statementLines, Collection $bookLines): array
    {
        $byAmount = $bookLines->groupBy('amount');
        $result = [];
        foreach ($statementLines as $line) {
            $date = Carbon::parse($line->txn_date);
            $result[$line->id] = collect($byAmount[$line->amount] ?? [])
                ->filter(fn ($b) => abs(Carbon::parse($b['date'])->diffInDays($date, false)) <= self::DAYS_WINDOW)
                ->sortBy(fn ($b) => abs(Carbon::parse($b['date'])->diffInDays($date, false)))
                ->pluck('id')->values()->all();
        }

        return $result;
    }

    public function match(BankStatementLine $line, int $journalLineId): void
    {
        DB::transaction(function () use ($line, $journalLineId) {
            $line = BankStatementLine::whereKey($line->id)->lockForUpdate()->firstOrFail();
            $book = JournalLine::where('company_id', $line->company_id)->whereKey($journalLineId)->lockForUpdate()->first();

            $error = match (true) {
                ! $line->isOpen() => 'This statement line is already matched or ignored.',
                $book === null || $book->account_id !== $line->account_id => 'Choose a transaction posted to this bank account.',
                BankStatementLine::where('journal_line_id', $book->id)->exists() => 'That transaction is already matched to another statement line.',
                Ledger::paise($book->debit) - Ledger::paise($book->credit) !== Ledger::paise($line->amount) => 'The amounts do not match.',
                default => null,
            };
            if ($error) {
                throw ValidationException::withMessages(['match' => $error]);
            }

            $line->update(['journal_line_id' => $book->id]);
        });
    }

    /** Match every open statement line that has exactly one candidate, which no other line also wants. */
    public function autoMatch(Account $account): int
    {
        $open = BankStatementLine::where('account_id', $account->id)->whereNull('journal_line_id')->whereNull('ignored_at')->get();
        $suggestions = $this->suggestions($open, $this->openBookLines($account));

        $wanted = collect($suggestions)->flatten()->countBy();
        $matched = 0;
        foreach ($suggestions as $lineId => $candidates) {
            if (count($candidates) === 1 && $wanted[$candidates[0]] === 1) {
                $this->match($open->firstWhere('id', $lineId), $candidates[0]);
                $matched++;
            }
        }

        return $matched;
    }

    /**
     * Record a statement line the books do not have yet (bank charges, interest, a transfer)
     * as a manual journal against another account, and match it straight away.
     */
    public function recordAndMatch(BankStatementLine $line, Account $other, User $user, NumberSeries $numbers): JournalEntry
    {
        return DB::transaction(function () use ($line, $other, $user, $numbers) {
            if (! $line->isOpen()) {
                throw ValidationException::withMessages(['match' => 'This statement line is already matched or ignored.']);
            }

            $company = $line->account->company;
            $paise = Ledger::paise($line->amount);
            $journal = JournalEntry::create([
                'company_id' => $company->id,
                'entry_date' => $line->txn_date,
                'journal_number' => $numbers->next($company, 'journal', Carbon::parse($line->txn_date),
                    fn (string $n) => JournalEntry::withoutGlobalScope('company')->where('company_id', $company->id)->where('journal_number', $n)->exists()),
                'reference' => $line->reference,
                'narration' => mb_substr('Bank: '.$line->description, 0, 500),
                'created_by' => $user->id,
            ]);
            $bankLine = $journal->lines()->create([
                'company_id' => $company->id, 'account_id' => $line->account_id,
                'debit' => $paise > 0 ? Ledger::rupees($paise) : 0, 'credit' => $paise < 0 ? Ledger::rupees(-$paise) : 0,
            ]);
            $journal->lines()->create([
                'company_id' => $company->id, 'account_id' => $other->id,
                'debit' => $paise < 0 ? Ledger::rupees(-$paise) : 0, 'credit' => $paise > 0 ? Ledger::rupees($paise) : 0,
            ]);

            $line->update(['journal_line_id' => $bankLine->id]);

            return $journal;
        });
    }
}
