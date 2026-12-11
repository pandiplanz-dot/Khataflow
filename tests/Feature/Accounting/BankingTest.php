<?php

namespace Tests\Feature\Accounting;

use App\Models\Account;
use App\Models\BankStatementLine;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\PaymentMode;
use App\Models\User;
use App\Services\Ledger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Feature\Sales\SalesTestHelpers;
use Tests\TestCase;

class BankingTest extends TestCase
{
    use RefreshDatabase, SalesTestHelpers;

    private Account $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCompany();
        $this->bank = Account::where('system_key', 'bank')->firstOrFail();
    }

    private function csv(string $body, string $name = 'statement.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $body);
    }

    /** HDFC-style export: account details above the table, separate withdrawal/deposit columns. */
    private function hdfcStatement(): UploadedFile
    {
        $d = today()->format('d/m/y');

        return $this->csv(implode("\n", [
            'HDFC BANK Ltd.,,,,,',
            'Account No :,50100012345678,,,,',
            '',
            'Date,Narration,Chq./Ref.No.,Withdrawal Amt.,Deposit Amt.,Closing Balance',
            "{$d},UPI-CUSTOMER-PAYMENT,UTR998877,,\"2,360.00\",\"2,360.00\"",
            "{$d},BANK CHARGES,,118.00,,\"2,242.00\"",
            '',
            'Closing balance,,,,,2242.00',
        ]));
    }

    /** A sent invoice of 2,360 paid in full by bank transfer today. */
    private function paidInvoice(): void
    {
        $this->post('/invoices', $this->invoicePayload($this->customer()))->assertSessionHasNoErrors();
        $invoice = Invoice::latest('id')->first();
        $this->post(route('invoices.mark-sent', $invoice));
        $this->post('/payments', [
            'contact_id' => $invoice->contact_id,
            'payment_date' => today()->toDateString(),
            'payment_mode_id' => PaymentMode::where('name', 'Bank transfer')->value('id'),
            'amount' => '2360',
            'allocations' => [['invoice_id' => $invoice->id, 'amount' => '2360']],
        ])->assertSessionHasNoErrors();
    }

    public function test_bank_accounts_can_be_added_with_details()
    {
        $this->post(route('banking.store'), [
            'name' => 'ICICI Current A/c', 'bank_name' => 'ICICI Bank', 'bank_account_number' => '000405012345', 'bank_ifsc' => 'icic0000004',
        ])->assertRedirect();

        $account = Account::where('name', 'ICICI Current A/c')->firstOrFail();
        $this->assertSame(['asset', 'bank', 'ICIC0000004'], [$account->type, $account->sub_type, $account->bank_ifsc]);
        $this->get(route('banking.index'))->assertInertia(fn ($p) => $p->has('accounts', 2));

        $this->post(route('banking.store'), ['name' => 'Bad', 'bank_ifsc' => 'ICIC1234'])->assertSessionHasErrors('bank_ifsc');
        // Only bank accounts open in banking.
        $this->get(route('banking.show', Account::where('system_key', 'cash')->first()))->assertNotFound();
    }

    public function test_statement_import_reads_bank_layouts_and_skips_duplicates()
    {
        $this->post(route('banking.import', $this->bank), ['file' => $this->hdfcStatement()])->assertSessionHasNoErrors();

        $lines = BankStatementLine::orderBy('id')->get();
        $this->assertCount(2, $lines);
        $this->assertSame(['2360.00', '-118.00'], $lines->pluck('amount')->all());
        $this->assertSame('UTR998877', $lines[0]->reference);
        $this->assertSame(today()->toDateString(), $lines[0]->txn_date->toDateString());

        // Importing the same file again adds nothing.
        $this->post(route('banking.import', $this->bank), ['file' => $this->hdfcStatement()]);
        $this->assertSame(2, BankStatementLine::count());

        // One signed amount column, ISO dates, "Dr" suffix.
        $this->post(route('banking.import', $this->bank), ['file' => $this->csv("Txn Date,Description,Amount\n2026-11-02,Interest,45.50\n2026-11-03,ATM,500.00 Dr\n")])
            ->assertSessionHasNoErrors();
        $this->assertSame('-500.00', BankStatementLine::where('description', 'ATM')->value('amount'));

        $this->post(route('banking.import', $this->bank), ['file' => $this->csv("Foo,Bar\n1,2\n")])->assertSessionHasErrors('file');
    }

    public function test_import_auto_matches_a_single_clear_candidate()
    {
        $this->paidInvoice();
        $this->post(route('banking.import', $this->bank), ['file' => $this->hdfcStatement()])->assertSessionHasNoErrors();

        $receipt = BankStatementLine::where('amount', '2360')->first();
        $this->assertNotNull($receipt->journal_line_id);
        $this->assertTrue(BankStatementLine::where('amount', '-118')->first()->isOpen());

        $this->get(route('banking.show', $this->bank))->assertInertia(fn ($p) => $p
            ->where('summary.matched', 1)
            ->where('summary.open_statement', 1)
            ->where('summary.statement_balance', '2242.00')
            ->where('summary.book_balance', '2360.00'));
    }

    public function test_bank_charges_are_recorded_as_a_journal_and_matched()
    {
        $this->post(route('banking.import', $this->bank), ['file' => $this->hdfcStatement()]);
        $charges = BankStatementLine::where('amount', '-118')->first();
        $expense = Account::where('type', 'expense')->where('name', 'like', '%Bank%')->first()
            ?? Account::where('type', 'expense')->firstOrFail();

        // Receivable is not allowed: it is kept for documents only.
        $this->post(route('statement-lines.record', $charges), ['account_id' => Account::where('system_key', 'receivable')->value('id')])
            ->assertSessionHasErrors('account_id');

        $this->post(route('statement-lines.record', $charges), ['account_id' => $expense->id])->assertSessionHasNoErrors();

        $journal = JournalEntry::whereNotNull('journal_number')->latest('id')->firstOrFail();
        $this->assertSame('118.00', $journal->lines()->where('account_id', $expense->id)->value('debit'));
        $this->assertSame('118.00', $journal->lines()->where('account_id', $this->bank->id)->value('credit'));
        $this->assertNotNull($charges->fresh()->journal_line_id);

        // A matched line cannot be recorded twice.
        $this->post(route('statement-lines.record', $charges), ['account_id' => $expense->id])->assertSessionHasErrors('match');
    }

    public function test_manual_match_checks_amount_and_account_and_can_be_undone()
    {
        $this->paidInvoice();
        $this->post(route('banking.import', $this->bank), ['file' => $this->csv("Date,Narration,Withdrawal,Deposit\n".today()->subDays(20)->format('d/m/Y').",NEFT IN,,2360\n".today()->format('d/m/Y').",FEE,10,\n")]);

        // 20 days apart: no automatic match, but a manual match is allowed.
        $receipt = BankStatementLine::where('amount', '2360')->first();
        $this->assertTrue($receipt->isOpen());
        $bookLine = \DB::table('journal_lines')->where('account_id', $this->bank->id)->where('debit', 2360)->value('id');

        $fee = BankStatementLine::where('amount', '-10')->first();
        $this->post(route('statement-lines.match', $fee), ['journal_line_id' => $bookLine])->assertSessionHasErrors('match');
        $receivableLine = \DB::table('journal_lines')->where('account_id', Account::where('system_key', 'receivable')->value('id'))->value('id');
        $this->post(route('statement-lines.match', $receipt), ['journal_line_id' => $receivableLine])->assertSessionHasErrors('match');

        $this->post(route('statement-lines.match', $receipt), ['journal_line_id' => $bookLine])->assertSessionHasNoErrors();
        $this->assertSame($bookLine, $receipt->fresh()->journal_line_id);

        $this->post(route('statement-lines.ignore', $fee))->assertSessionHasNoErrors();
        $this->assertNotNull($fee->fresh()->ignored_at);

        $this->post(route('statement-lines.unmatch', $receipt));
        $this->assertTrue($receipt->fresh()->isOpen());
    }

    public function test_matches_survive_editing_the_document()
    {
        $this->paidInvoice();
        $this->post(route('banking.import', $this->bank), ['file' => $this->hdfcStatement()]);
        $receipt = BankStatementLine::where('amount', '2360')->first();
        $this->assertNotNull($receipt->journal_line_id);

        // Re-posting the payment (e.g. after the mode account is touched) replaces its journal lines.
        app(Ledger::class)->rebuild($this->admin->currentCompany);

        $this->assertNotNull($receipt->fresh()->journal_line_id);
        $this->assertSame(
            $this->bank->id,
            \DB::table('journal_lines')->where('id', $receipt->fresh()->journal_line_id)->value('account_id'),
        );
    }

    public function test_undoing_an_import_keeps_matched_lines()
    {
        $this->paidInvoice();
        $this->post(route('banking.import', $this->bank), ['file' => $this->hdfcStatement()]);
        $batch = BankStatementLine::value('import_batch');

        $this->delete(route('banking.imports.destroy', [$this->bank, $batch]))->assertSessionHasNoErrors();
        $this->assertSame(1, BankStatementLine::count()); // the matched receipt stays
    }

    public function test_staff_cannot_reconcile_and_companies_are_isolated()
    {
        $this->post(route('banking.import', $this->bank), ['file' => $this->hdfcStatement()]);
        $line = BankStatementLine::first();

        $staff = $this->memberWithRole('Staff');
        $this->actingAs($staff)->get(route('banking.index'))->assertForbidden();

        $outsider = User::factory()->withCompany()->create();
        $this->actingAs($outsider)->get(route('banking.show', $this->bank))->assertNotFound();
        $this->actingAs($outsider)->post(route('statement-lines.ignore', $line))->assertNotFound();
    }
}
