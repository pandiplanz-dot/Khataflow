<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row of a bank statement. Matched to the journal line that records the same money
 * in the books, or ignored (e.g. a line the bank reversed the same day).
 */
class BankStatementLine extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'account_id', 'txn_date', 'description', 'reference', 'amount', 'balance', 'journal_line_id', 'ignored_at', 'fingerprint', 'import_batch'];

    protected function casts(): array
    {
        return [
            'txn_date' => 'date:Y-m-d',
            'amount' => 'decimal:2',
            'balance' => 'decimal:2',
            'account_id' => 'integer',
            'journal_line_id' => 'integer',
            'ignored_at' => 'datetime',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function journalLine(): BelongsTo
    {
        return $this->belongsTo(JournalLine::class);
    }

    public function isOpen(): bool
    {
        return $this->journal_line_id === null && $this->ignored_at === null;
    }
}
