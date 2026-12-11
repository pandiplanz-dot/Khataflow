<?php

namespace App\Services;

use App\Models\Account;
use App\Models\BankStatementLine;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Reads a bank statement exported as CSV.
 *
 * Indian banks name their columns differently ("Narration", "Particulars", "Withdrawal Amt.",
 * "Chq./Ref.No."…) and often put a few lines of account details above the table, so the
 * header row is searched for and columns are recognised by name. Amounts come either as
 * separate withdrawal/deposit columns or as one signed amount column.
 */
class StatementImporter
{
    public const MAX_ROWS = 5000;

    private const COLUMNS = [
        'date' => ['date', 'txndate', 'transactiondate', 'valuedate', 'postdate', 'postingdate', 'trandate'],
        'description' => ['description', 'narration', 'particulars', 'details', 'remarks', 'transactiondetails', 'transactionremarks'],
        'reference' => ['reference', 'ref', 'refno', 'chequeno', 'chqno', 'chqrefno', 'referenceno', 'utr', 'chequerefno', 'refnochequeno'],
        'debit' => ['debit', 'withdrawal', 'withdrawals', 'withdrawalamt', 'withdrawalamount', 'dr', 'debitamount', 'paidout'],
        'credit' => ['credit', 'deposit', 'deposits', 'depositamt', 'depositamount', 'cr', 'creditamount', 'paidin'],
        'amount' => ['amount', 'txnamount', 'transactionamount'],
        'balance' => ['balance', 'closingbalance', 'runningbalance', 'availablebalance'],
    ];

    private const DATE_FORMATS = ['d/m/Y', 'd-m-Y', 'Y-m-d', 'd.m.Y', 'd/m/y', 'd-m-y', 'd M Y', 'd-M-Y', 'd M y', 'd-M-y', 'j/n/Y', 'j-n-Y'];

    /** @return array{imported: int, skipped: int, batch: string} */
    public function import(Account $account, UploadedFile $file): array
    {
        $rows = $this->parse($file);
        $batch = (string) Str::uuid();
        $imported = $skipped = 0;
        $seen = [];

        DB::transaction(function () use ($rows, $account, $batch, &$imported, &$skipped, &$seen) {
            foreach ($rows as $row) {
                // Identical rows in one file are kept apart by how many times they occur,
                // so re-importing the same file adds nothing.
                $key = implode('|', [$row['date'], $row['amount'], $row['description'], $row['reference'], $row['balance']]);
                $seen[$key] = ($seen[$key] ?? 0) + 1;
                $fingerprint = hash('sha256', $key.'#'.$seen[$key]);

                $line = BankStatementLine::firstOrCreate(
                    ['account_id' => $account->id, 'fingerprint' => $fingerprint],
                    [
                        'company_id' => $account->company_id,
                        'txn_date' => $row['date'],
                        'description' => $row['description'],
                        'reference' => $row['reference'],
                        'amount' => $row['amount'],
                        'balance' => $row['balance'],
                        'import_batch' => $batch,
                    ],
                );
                $line->wasRecentlyCreated ? $imported++ : $skipped++;
            }
        });

        return ['imported' => $imported, 'skipped' => $skipped, 'batch' => $batch];
    }

    /** @return list<array{date: string, description: string, reference: ?string, amount: string, balance: ?string}> */
    public function parse(UploadedFile $file): array
    {
        $handle = fopen($file->getRealPath(), 'r');
        $lines = [];
        while (($cells = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $lines[] = $cells;
            if (count($lines) > self::MAX_ROWS + 30) {
                break;
            }
        }
        fclose($handle);

        [$headerIndex, $map] = $this->findHeader($lines);
        $rows = [];
        foreach (array_slice($lines, $headerIndex + 1) as $n => $cells) {
            $cell = fn (string $col) => isset($map[$col]) ? trim((string) ($cells[$map[$col]] ?? '')) : '';
            $rawDate = $cell('date');
            if ($rawDate === '') {
                continue; // blank lines and footers such as "Closing balance"
            }
            $date = $this->date($rawDate);
            if ($date === null) {
                continue;
            }

            $amount = isset($map['amount'])
                ? $this->amount($cell('amount'))
                : $this->amount($cell('credit')) - $this->amount($cell('debit'));
            if ($amount === 0) {
                continue;
            }

            $rows[] = [
                'date' => $date,
                'description' => mb_substr($cell('description') ?: '(no description)', 0, 255),
                'reference' => mb_substr($cell('reference'), 0, 60) ?: null,
                'amount' => Ledger::rupees($amount),
                'balance' => isset($map['balance']) && $cell('balance') !== '' ? Ledger::rupees($this->amount($cell('balance'))) : null,
            ];
            if (count($rows) > self::MAX_ROWS) {
                throw ValidationException::withMessages(['file' => 'The statement has more than '.self::MAX_ROWS.' transactions. Split it by month.']);
            }
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'No transactions were found below the header row.']);
        }

        return $rows;
    }

    /** The header is the first row, within the first 30, that names a date, a description and amounts. */
    private function findHeader(array $lines): array
    {
        foreach (array_slice($lines, 0, 30) as $index => $cells) {
            $map = [];
            foreach ($cells as $position => $label) {
                $normal = preg_replace('/[^a-z]/', '', strtolower((string) $label));
                foreach (self::COLUMNS as $column => $names) {
                    if (! isset($map[$column]) && in_array($normal, $names, true)) {
                        $map[$column] = $position;
                    }
                }
            }
            $hasAmounts = isset($map['amount']) || (isset($map['debit']) && isset($map['credit']));
            if (isset($map['date'], $map['description']) && $hasAmounts) {
                return [$index, $map];
            }
        }

        throw ValidationException::withMessages([
            'file' => 'Could not find the column headings. The file needs a Date, a Description (or Narration) column, and either Withdrawal and Deposit columns or one Amount column.',
        ]);
    }

    private function date(string $value): ?string
    {
        $value = preg_replace('/\s+/', ' ', $value);
        foreach (self::DATE_FORMATS as $format) {
            // Round-tripping rejects overflowing dates such as 31/02/2026.
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $value);
            if ($date !== false && strcasecmp($date->format($format), $value) === 0) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    /** "1,23,456.78", "₹ 500", "(250.00)", "100.00 Dr" → signed paise. */
    private function amount(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-') {
            return 0;
        }
        $negative = str_starts_with($value, '(') || str_starts_with($value, '-') || preg_match('/\bdr\.?$/i', $value);
        $number = preg_replace('/[^0-9.]/', '', $value);
        if ($number === '' || ! is_numeric($number)) {
            return 0;
        }

        return ($negative ? -1 : 1) * Ledger::paise($number);
    }
}
