<?php

namespace Tests\Feature\Accounting;

use App\Models\Account;
use App\Models\Bill;
use App\Models\Contact;
use App\Models\CreditNote;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\PaymentMode;
use App\Models\User;
use App\Services\Ledger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Sales\SalesTestHelpers;
use Tests\TestCase;

class LedgerTest extends TestCase
{
    use RefreshDatabase, SalesTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCompany();
    }

    /** Net debit (positive) or credit (negative) on a system account, in rupees. */
    private function balance(string $systemKey): string
    {
        $id = Account::where('system_key', $systemKey)->value('id');
        $row = \DB::table('journal_lines')->where('account_id', $id)->selectRaw('COALESCE(SUM(debit),0) - COALESCE(SUM(credit),0) as net')->first();

        return number_format((float) $row->net, 2, '.', '');
    }

    /** A sent invoice for 2,360.00 (2 × 1,000 + 18% GST, intra-state). */
    private function sentInvoice(?Contact $customer = null): Invoice
    {
        $this->post('/invoices', $this->invoicePayload($customer ?? $this->customer()))->assertSessionHasNoErrors();
        $invoice = Invoice::latest('id')->first();
        $this->post(route('invoices.mark-sent', $invoice));

        return $invoice->fresh();
    }

    private function vendor(): Contact
    {
        return $this->customer('33', ['type' => Contact::VENDOR, 'gst_treatment' => 'registered', 'gstin' => '33AAACV1234A1Z5']);
    }

    private function receive(Invoice $invoice, string $amount, string $mode = 'Bank transfer'): void
    {
        $this->post('/payments', [
            'contact_id' => $invoice->contact_id,
            'payment_date' => today()->toDateString(),
            'payment_mode_id' => PaymentMode::where('name', $mode)->value('id'),
            'amount' => $amount,
            'allocations' => [['invoice_id' => $invoice->id, 'amount' => $amount]],
        ])->assertSessionHasNoErrors();
    }

    public function test_new_company_gets_a_chart_of_accounts_with_linked_modes_and_categories()
    {
        $this->assertSame(20 + ExpenseCategory::count(), Account::count());
        $this->assertSame(Account::idFor($this->admin->current_company_id, 'cash'), PaymentMode::where('name', 'Cash')->value('account_id'));
        $this->assertSame(Account::idFor($this->admin->current_company_id, 'bank'), PaymentMode::where('name', 'UPI')->value('account_id'));
        $rent = ExpenseCategory::where('name', 'Rent')->first();
        $this->assertSame('Rent', $rent->account->name);
        $this->assertSame('expense', $rent->account->type);
    }

    public function test_draft_invoices_do_not_post_and_sent_ones_post_a_balanced_entry()
    {
        $this->post('/invoices', $this->invoicePayload($this->customer()));
        $this->assertSame(0, JournalEntry::count());

        $invoice = Invoice::first();
        $this->post(route('invoices.mark-sent', $invoice));

        $entry = JournalEntry::with('lines')->sole();
        $this->assertSame('invoice', $entry->source_type);
        $this->assertSame($entry->lines->sum('debit'), $entry->lines->sum('credit'));
        $this->assertSame('2360.00', $this->balance('receivable'));
        $this->assertSame('-2000.00', $this->balance('sales'));
        $this->assertSame('-180.00', $this->balance('output_cgst'));
        $this->assertSame('-180.00', $this->balance('output_sgst'));
        $this->assertSame($invoice->contact_id, $entry->lines->firstWhere('debit', '>', 0)->contact_id);
    }

    public function test_voiding_an_invoice_removes_its_entry()
    {
        $invoice = $this->sentInvoice();
        $this->post(route('invoices.void', $invoice));

        $this->assertSame(0, JournalEntry::count());
    }

    public function test_payments_move_money_from_receivable_to_the_mode_account()
    {
        $invoice = $this->sentInvoice();
        $this->receive($invoice, '1000', 'Cash');
        $this->receive($invoice, '1360', 'UPI');

        $this->assertSame('0.00', $this->balance('receivable'));
        $this->assertSame('1000.00', $this->balance('cash'));
        $this->assertSame('1360.00', $this->balance('bank'));

        // Deleting a payment takes its entry away again.
        $this->delete(route('payments.destroy', Payment::where('amount', 1000)->first()));
        $this->assertSame('1000.00', $this->balance('receivable'));
        $this->assertSame('0.00', $this->balance('cash'));
    }

    public function test_credit_note_reverses_sales_and_output_tax()
    {
        $invoice = $this->sentInvoice();
        $this->post('/credit-notes', [
            'invoice_id' => $invoice->id,
            'credit_note_date' => today()->toDateString(),
            'reason' => 'sales_return',
            'lines' => [['name' => 'Returned', 'quantity' => 1, 'rate' => '1000', 'tax_preference' => 'taxable', 'tax_rate_id' => $this->rateId(18)]],
        ])->assertSessionHasNoErrors();

        $this->assertSame('1180.00', $this->balance('receivable'));
        $this->assertSame('1000.00', $this->balance('sales_returns'));
        $this->assertSame('-90.00', $this->balance('output_cgst'));

        $this->delete(route('credit-notes.destroy', CreditNote::first()));
        $this->assertSame('2360.00', $this->balance('receivable'));
        $this->assertSame('0.00', $this->balance('sales_returns'));
    }

    public function test_bills_vendor_payments_and_expenses_post_to_purchases_input_tax_and_cash()
    {
        $vendor = $this->vendor();
        $this->post('/bills', [
            'contact_id' => $vendor->id,
            'bill_number' => 'B-1',
            'bill_date' => today()->toDateString(),
            'due_date' => today()->addDays(15)->toDateString(),
            'source_of_supply_id' => $vendor->place_of_supply_id,
            'lines' => [['name' => 'Stock', 'quantity' => 1, 'rate' => '1000', 'tax_preference' => 'taxable', 'tax_rate_id' => $this->rateId(18)]],
        ])->assertSessionHasNoErrors();

        $this->assertSame('1000.00', $this->balance('purchases'));
        $this->assertSame('90.00', $this->balance('input_cgst'));
        $this->assertSame('-1180.00', $this->balance('payable'));

        $this->post('/vendor-payments', [
            'contact_id' => $vendor->id,
            'payment_date' => today()->toDateString(),
            'payment_mode_id' => PaymentMode::where('name', 'Bank transfer')->value('id'),
            'amount' => '1180',
            'allocations' => [['bill_id' => Bill::value('id'), 'amount' => '1180']],
        ])->assertSessionHasNoErrors();
        $this->assertSame('0.00', $this->balance('payable'));
        $this->assertSame('-1180.00', $this->balance('bank'));

        $rent = ExpenseCategory::where('name', 'Rent')->first();
        $this->post('/expenses', [
            'expense_date' => today()->toDateString(),
            'expense_category_id' => $rent->id,
            'payment_mode_id' => PaymentMode::where('name', 'Cash')->value('id'),
            'amount' => '5900',
            'tax_rate_id' => $this->rateId(18),
            'amount_includes_tax' => true,
        ])->assertSessionHasNoErrors();

        $rentLines = \DB::table('journal_lines')->where('account_id', $rent->account_id)->sum('debit');
        $this->assertEquals(5000, $rentLines);
        $this->assertSame('-5900.00', $this->balance('cash'));
        $this->assertSame('540.00', $this->balance('input_cgst'));

        $this->delete(route('expenses.destroy', Expense::first()));
        $this->assertSame('0.00', $this->balance('cash'));
    }

    public function test_reports_tie_out()
    {
        $invoice = $this->sentInvoice();
        $this->receive($invoice, '2360');
        $vendor = $this->vendor();
        $this->post('/bills', [
            'contact_id' => $vendor->id, 'bill_number' => 'B-9',
            'bill_date' => today()->toDateString(), 'due_date' => today()->toDateString(),
            'source_of_supply_id' => $vendor->place_of_supply_id,
            'lines' => [['name' => 'Stock', 'quantity' => 1, 'rate' => '500', 'tax_preference' => 'taxable', 'tax_rate_id' => $this->rateId(18)]],
        ])->assertSessionHasNoErrors();

        $this->get(route('reports.trial-balance'))->assertOk()->assertInertia(fn ($p) => $p
            ->where('report.balanced', true)
            ->where('report.totals.debit', '2950.00'));

        // Sales 2,000 − purchases 500 = 1,500 profit.
        $this->get(route('reports.profit-and-loss'))->assertOk()->assertInertia(fn ($p) => $p
            ->where('report.grossProfit', '1500.00')
            ->where('report.netProfit', '1500.00'));

        // Bank 2,360 + input GST 90 = 2,450 = payable 590 + output GST 360 + profit 1,500.
        $this->get(route('reports.balance-sheet'))->assertOk()->assertInertia(fn ($p) => $p
            ->where('report.balanced', true)
            ->where('report.totalAssets', '2450.00')
            ->where('report.totalLiabilities', '950.00')
            ->where('report.totalEquity', '1500.00'));
    }

    public function test_rebuilding_the_ledger_gives_the_same_entries()
    {
        $invoice = $this->sentInvoice();
        $this->receive($invoice, '1000');
        $before = \DB::table('journal_lines')->orderBy('account_id')->orderBy('debit')->orderBy('credit')->get(['account_id', 'debit', 'credit'])->toArray();

        $count = app(Ledger::class)->rebuild($this->admin->currentCompany);

        $this->assertSame(2, $count);
        $this->assertEquals($before, \DB::table('journal_lines')->orderBy('account_id')->orderBy('debit')->orderBy('credit')->get(['account_id', 'debit', 'credit'])->toArray());
    }

    public function test_account_ledger_shows_running_balance()
    {
        $invoice = $this->sentInvoice();
        $this->receive($invoice, '1000');
        $receivable = Account::where('system_key', 'receivable')->first();

        $this->get(route('accounts.show', $receivable))->assertOk()->assertInertia(fn ($p) => $p
            ->has('ledger.rows', 2)
            ->where('ledger.rows.0.balance', '2360.00')
            ->where('ledger.rows.1.balance', '1360.00')
            ->where('ledger.closing', '1360.00'));
    }

    public function test_manual_journal_must_balance_and_cannot_touch_receivables()
    {
        $cash = Account::where('system_key', 'cash')->value('id');
        $capital = Account::where('name', 'like', 'Owner%capital')->value('id');

        $this->post('/journals', [
            'entry_date' => today()->toDateString(),
            'narration' => 'Capital introduced',
            'lines' => [['account_id' => $cash, 'debit' => '50000'], ['account_id' => $capital, 'credit' => '40000']],
        ])->assertSessionHasErrors('lines');

        $this->post('/journals', [
            'entry_date' => today()->toDateString(),
            'narration' => 'Bad',
            'lines' => [['account_id' => Account::where('system_key', 'receivable')->value('id'), 'debit' => '10'], ['account_id' => $cash, 'credit' => '10']],
        ])->assertSessionHasErrors('lines.0.account_id');

        $this->post('/journals', [
            'entry_date' => today()->toDateString(),
            'narration' => 'Capital introduced',
            'lines' => [['account_id' => $cash, 'debit' => '50,000'], ['account_id' => $capital, 'credit' => '50000'], ['account_id' => '', 'debit' => '']],
        ])->assertSessionHasNoErrors();

        $journal = JournalEntry::whereNull('source_type')->sole();
        $fy = $this->admin->currentCompany->financialYear(today());
        $this->assertSame("JV-{$fy}/0001", $journal->journal_number);
        $this->assertSame('50000.00', $this->balance('cash'));

        $this->delete(route('journals.destroy', $journal));
        $this->assertSame(0, JournalEntry::count());
    }

    public function test_automatic_entries_cannot_be_deleted_as_journals()
    {
        $this->sentInvoice();
        $this->delete(route('journals.destroy', JournalEntry::first()))->assertSessionHas('error');
        $this->assertSame(1, JournalEntry::count());
    }

    public function test_accounts_can_be_added_but_system_and_used_ones_are_protected()
    {
        $this->post('/accounts', ['name' => 'Office rent deposit', 'code' => '1600', 'type' => 'asset', 'sub_type' => 'current_asset'])
            ->assertSessionHasNoErrors();
        $this->post('/accounts', ['name' => 'Wrong section', 'type' => 'asset', 'sub_type' => 'payable'])
            ->assertSessionHasErrors('sub_type');
        $this->post('/accounts', ['name' => 'Sales', 'type' => 'income', 'sub_type' => 'income'])
            ->assertSessionHasErrors('name');

        $deposit = Account::where('name', 'Office rent deposit')->first();
        $this->delete(route('accounts.destroy', $deposit))->assertSessionHas('success');

        $sales = Account::where('system_key', 'sales')->first();
        $this->delete(route('accounts.destroy', $sales))->assertSessionHas('error');
        // Renaming a system account is fine, but its type stays.
        $this->put(route('accounts.update', $sales), ['name' => 'Revenue', 'type' => 'expense', 'sub_type' => 'expense'])->assertSessionHasNoErrors();
        $this->assertSame('Revenue', $sales->fresh()->name);
        $this->assertSame('income', $sales->fresh()->type);
    }

    public function test_staff_cannot_see_accounts_or_reports_and_companies_are_isolated()
    {
        $staff = $this->memberWithRole('Staff');
        $this->actingAs($staff)->get('/reports/profit-and-loss')->assertForbidden();
        $this->actingAs($staff)->get('/accounts')->assertForbidden();

        $outsider = User::factory()->withCompany()->create();
        $this->actingAs($outsider)->get(route('accounts.show', Account::withoutGlobalScope('company')->where('company_id', $this->admin->current_company_id)->first()))
            ->assertNotFound();
    }

    public function test_changing_a_payment_mode_account_moves_past_payments()
    {
        $invoice = $this->sentInvoice();
        $this->receive($invoice, '1000', 'UPI');
        $this->assertSame('1000.00', $this->balance('bank'));

        $upi = PaymentMode::where('name', 'UPI')->first();
        $this->put(route('payment-modes.update', $upi), ['name' => 'UPI', 'account_id' => Account::where('system_key', 'cash')->value('id')])
            ->assertSessionHasNoErrors();

        $this->assertSame('0.00', $this->balance('bank'));
        $this->assertSame('1000.00', $this->balance('cash'));

        // Only cash or bank accounts can hold a payment mode's money.
        $this->put(route('payment-modes.update', $upi), ['name' => 'UPI', 'account_id' => Account::where('system_key', 'sales')->value('id')])
            ->assertSessionHasErrors('account_id');
    }

    public function test_new_expense_category_gets_its_own_account()
    {
        $this->post(route('expense-categories.store'), ['name' => 'Courier'])->assertSessionHasNoErrors();

        $category = ExpenseCategory::where('name', 'Courier')->first();
        $this->assertSame('Courier', $category->account->name);
        $this->assertSame('expense', $category->account->type);
    }
}
