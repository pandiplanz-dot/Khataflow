<?php

namespace App\Services;

use App\Models\Account;
use App\Models\BankStatementLine;
use App\Models\Bill;
use App\Models\Company;
use App\Models\CreditNote;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\PaymentMode;
use App\Models\VendorPayment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Turns business documents into double-entry journal entries.
 *
 * Every invoice, credit note, payment, bill, vendor payment and expense keeps exactly one
 * journal entry in step with it: sync() replaces the entry whenever the document is saved,
 * remove() drops it when the document is deleted. Documents that are not "real" yet
 * (draft or void invoices) have no entry. All amounts are handled in paise.
 *
 * Posting rules
 *   Invoice        Dr Receivable (total)      Cr Sales (taxable), Cr Output GST, ± Rounding
 *   Credit note    Dr Sales returns, Dr Output GST          Cr Receivable (total), ± Rounding
 *   Payment in     Dr Cash/Bank (by payment mode)           Cr Receivable
 *   Bill           Dr Purchases (taxable), Dr Input GST     Cr Payable (total), ± Rounding
 *   Payment out    Dr Payable                               Cr Cash/Bank
 *   Expense        Dr category's account, Dr Input GST     Cr Cash/Bank
 */
class Ledger
{
    /** Models that post automatically, with the short names stored as journal_entries.source_type. */
    public const SOURCES = [
        'invoice' => Invoice::class,
        'credit_note' => CreditNote::class,
        'payment' => Payment::class,
        'bill' => Bill::class,
        'vendor_payment' => VendorPayment::class,
        'expense' => Expense::class,
    ];

    /** @var array<int, array{0:int,1:int,2:?int,3:?string}> [account id, signed paise (+ debit / − credit), contact id, description] */
    private array $lines = [];

    private int $companyId;

    public function sync(Model $document): void
    {
        DB::transaction(function () use ($document) {
            $this->lines = [];
            $this->companyId = (int) $document->company_id;
            $entry = $this->build($document);
            if ($entry === null || $this->lines === []) {
                $this->remove($document);

                return;
            }

            $this->assertBalanced($document);

            // Update the existing entry in place, so it keeps its place in the ledger
            // (a payment changing an invoice's status must not move the invoice after it).
            $journal = JournalEntry::withoutGlobalScope('company')->firstOrNew([
                'source_type' => $document->getMorphClass(),
                'source_id' => $document->getKey(),
            ]);
            $journal->fill([
                'company_id' => $this->companyId,
                'entry_date' => $entry['date'],
                'narration' => mb_substr($entry['narration'], 0, 500),
            ])->save();
            // Bank statement lines matched to the old lines, to carry over to the new ones.
            $matched = $journal->exists
                ? BankStatementLine::withoutGlobalScope('company')->whereIn('journal_line_id', $journal->lines()->pluck('id'))->get()
                : collect();
            $journal->lines()->delete();

            $created = [];
            foreach ($this->merged() as [$accountId, $paise, $contactId, $description]) {
                $created[] = $journal->lines()->create([
                    'company_id' => $this->companyId,
                    'account_id' => $accountId,
                    'contact_id' => $contactId,
                    'debit' => $paise > 0 ? self::rupees($paise) : 0,
                    'credit' => $paise < 0 ? self::rupees(-$paise) : 0,
                    'description' => $description,
                ]);
            }

            // A match survives an edit only while the bank-side amount is unchanged.
            foreach ($matched as $statementLine) {
                $same = collect($created)->first(fn ($l) => $l->account_id === $statementLine->account_id
                    && self::paise($l->debit) - self::paise($l->credit) === self::paise($statementLine->amount));
                $statementLine->update(['journal_line_id' => $same?->id]);
            }
        });
    }

    public function remove(Model $document): void
    {
        JournalEntry::withoutGlobalScope('company')
            ->where('source_type', $document->getMorphClass())
            ->where('source_id', $document->getKey())
            ->delete(); // lines cascade
    }

    /** Re-post every document of a company from scratch, e.g. after changing the posting rules. */
    public function rebuild(Company $company): int
    {
        return DB::transaction(function () use ($company) {
            // Entries are re-posted in place (keeping bank matches); any left over belong to
            // documents that no longer exist and are removed afterwards.
            $entries = JournalEntry::withoutGlobalScope('company')->where('company_id', $company->id)->whereNotNull('source_type');
            $stale = (clone $entries)->pluck('id')->flip();

            $count = 0;
            foreach (self::SOURCES as $type => $class) {
                $class::withoutGlobalScope('company')->where('company_id', $company->id)->orderBy('id')
                    ->each(function (Model $document) use (&$count, &$stale, $entries, $type) {
                        $this->sync($document);
                        $id = (clone $entries)->where('source_type', $type)->where('source_id', $document->getKey())->value('id');
                        unset($stale[$id]);
                        $count++;
                    });
            }

            if ($stale->isNotEmpty()) {
                JournalEntry::withoutGlobalScope('company')->whereIn('id', $stale->keys())->delete();
            }

            return $count;
        });
    }

    /** @return array{date: mixed, narration: string}|null */
    private function build(Model $doc): ?array
    {
        return match (true) {
            $doc instanceof Invoice => $this->invoice($doc),
            $doc instanceof CreditNote => $this->creditNote($doc),
            $doc instanceof Payment => $this->paymentReceived($doc),
            $doc instanceof Bill => $this->bill($doc),
            $doc instanceof VendorPayment => $this->paymentMade($doc),
            $doc instanceof Expense => $this->expense($doc),
            default => throw new LogicException('No posting rule for '.$doc::class),
        };
    }

    private function invoice(Invoice $invoice): ?array
    {
        if (in_array($invoice->status, [Invoice::DRAFT, Invoice::VOID], true)) {
            return null;
        }

        $this->debit('receivable', $invoice->total, $invoice->contact_id);
        $this->credit('sales', $invoice->subtotal);
        $this->outputTax($invoice, -1);
        $this->credit('rounding', $invoice->round_off);

        return ['date' => $invoice->invoice_date, 'narration' => "Invoice {$invoice->invoice_number} · {$invoice->customer_name}"];
    }

    private function creditNote(CreditNote $note): array
    {
        $this->debit('sales_returns', $note->subtotal);
        $this->outputTax($note, 1);
        $this->debit('rounding', $note->round_off);
        $this->credit('receivable', $note->total, $note->contact_id);

        return ['date' => $note->credit_note_date, 'narration' => "Credit note {$note->credit_note_number} · {$note->customer_name}"];
    }

    private function paymentReceived(Payment $payment): array
    {
        $this->debit($this->modeAccount($payment->payment_mode_id), $payment->amount);
        $this->credit('receivable', $payment->amount, $payment->contact_id);

        return ['date' => $payment->payment_date, 'narration' => "Payment {$payment->payment_number} received"];
    }

    private function bill(Bill $bill): array
    {
        $this->debit('purchases', $bill->subtotal);
        $this->inputTax($bill->cgst_total, $bill->sgst_total, $bill->igst_total);
        $this->debit('rounding', $bill->round_off);
        $this->credit('payable', $bill->total, $bill->contact_id);

        return ['date' => $bill->bill_date, 'narration' => "Bill {$bill->bill_number} · {$bill->vendor_name}"];
    }

    private function paymentMade(VendorPayment $payment): array
    {
        $this->debit('payable', $payment->amount, $payment->contact_id);
        $this->credit($this->modeAccount($payment->payment_mode_id), $payment->amount);

        return ['date' => $payment->payment_date, 'narration' => "Payment {$payment->payment_number} made"];
    }

    private function expense(Expense $expense): array
    {
        $category = ExpenseCategory::withoutGlobalScope('company')->find($expense->expense_category_id);
        $account = $category?->account_id ?? ExpenseCategory::accountFor($this->companyId, $category?->name ?? 'Miscellaneous');

        $this->debit($account, $expense->taxable_amount, $expense->contact_id);
        $this->inputTax($expense->cgst_amount, $expense->sgst_amount, $expense->igst_amount);
        $this->credit($this->modeAccount($expense->payment_mode_id), $expense->total);

        return ['date' => $expense->expense_date, 'narration' => 'Expense · '.($category?->name ?? 'Uncategorised').($expense->reference ? " · {$expense->reference}" : '')];
    }

    /** $sign = -1 credits output GST (sale), +1 debits it (credit note reverses it). */
    private function outputTax(Model $doc, int $sign): void
    {
        foreach (['cgst' => $doc->cgst_total, 'sgst' => $doc->sgst_total, 'igst' => $doc->igst_total] as $head => $amount) {
            $this->post("output_{$head}", $sign * self::paise($amount));
        }
    }

    private function inputTax($cgst, $sgst, $igst): void
    {
        $this->debit('input_cgst', $cgst);
        $this->debit('input_sgst', $sgst);
        $this->debit('input_igst', $igst);
    }

    private function modeAccount(?int $modeId): int
    {
        $mode = $modeId ? PaymentMode::withoutGlobalScope('company')->find($modeId) : null;

        return $mode?->account_id ?? Account::idFor($this->companyId, 'bank');
    }

    /** Amounts may be negative (e.g. rounding down), which simply flips the side. */
    private function debit(int|string $account, $amount, ?int $contactId = null): void
    {
        $this->post($account, self::paise($amount), $contactId);
    }

    private function credit(int|string $account, $amount, ?int $contactId = null): void
    {
        $this->post($account, -self::paise($amount), $contactId);
    }

    private function post(int|string $account, int $paise, ?int $contactId = null): void
    {
        if ($paise === 0) {
            return;
        }
        $accountId = is_int($account) ? $account : Account::idFor($this->companyId, $account);
        $this->lines[] = [$accountId, $paise, $contactId, null];
    }

    /** One line per account and contact, so an entry reads cleanly in the ledger. */
    private function merged(): array
    {
        $merged = [];
        foreach ($this->lines as [$accountId, $paise, $contactId, $description]) {
            $key = $accountId.':'.($contactId ?? '');
            $merged[$key] ??= [$accountId, 0, $contactId, $description];
            $merged[$key][1] += $paise;
        }

        return array_values(array_filter($merged, fn ($l) => $l[1] !== 0));
    }

    private function assertBalanced(Model $doc): void
    {
        $sum = array_sum(array_column($this->lines, 1));
        if ($sum !== 0) {
            throw new LogicException(sprintf('Journal for %s #%s is out of balance by %s.', $doc::class, $doc->getKey(), self::rupees($sum)));
        }
    }

    public static function paise($amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    public static function rupees(int $paise): string
    {
        return number_format($paise / 100, 2, '.', '');
    }
}
