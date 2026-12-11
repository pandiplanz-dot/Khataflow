<?php

namespace Tests\Feature\Purchases;

use App\Models\Bill;
use App\Models\Contact;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\PaymentMode;
use App\Models\VendorPayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Sales\SalesTestHelpers;
use Tests\TestCase;

class VendorPaymentsAndExpensesTest extends TestCase
{
    use RefreshDatabase, SalesTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCompany();
    }

    private function vendor(string $stateCode = '33'): Contact
    {
        return $this->customer($stateCode, ['type' => Contact::VENDOR, 'gst_treatment' => 'registered', 'gstin' => $stateCode.'AAACV1234A1Z5']);
    }

    /** A bill for 1,180.00 (1,000 + 18% GST). */
    private function bill(Contact $vendor, string $number = 'B-1'): Bill
    {
        $this->post('/bills', [
            'contact_id' => $vendor->id,
            'bill_number' => $number,
            'bill_date' => today()->toDateString(),
            'due_date' => today()->addDays(15)->toDateString(),
            'source_of_supply_id' => $vendor->place_of_supply_id,
            'lines' => [['name' => 'Service', 'quantity' => 1, 'rate' => '1000', 'tax_preference' => 'taxable', 'tax_rate_id' => $this->rateId(18)]],
        ])->assertSessionHasNoErrors();

        return Bill::latest('id')->first();
    }

    private function pay(Contact $vendor, string $amount, array $allocations): TestResponse
    {
        return $this->post('/vendor-payments', [
            'contact_id' => $vendor->id,
            'payment_date' => today()->toDateString(),
            'payment_mode_id' => PaymentMode::where('name', 'Bank transfer')->value('id'),
            'amount' => $amount,
            'allocations' => $allocations,
        ]);
    }

    public function test_paying_bills_updates_their_status_and_numbering()
    {
        $vendor = $this->vendor();
        $first = $this->bill($vendor, 'B-1');
        $second = $this->bill($vendor, 'B-2');

        $this->pay($vendor, '1680', [
            ['bill_id' => $first->id, 'amount' => '1180'],
            ['bill_id' => $second->id, 'amount' => '500'],
        ])->assertSessionHasNoErrors();

        $this->assertSame(Bill::PAID, $first->fresh()->status);
        $this->assertSame(Bill::PARTIALLY_PAID, $second->fresh()->status);
        $this->assertSame('680.00', $second->fresh()->balance_due);
        $fy = $this->admin->currentCompany->financialYear(today());
        $this->assertSame("PM-{$fy}/0001", VendorPayment::value('payment_number'));
    }

    public function test_overpaying_a_bill_is_rejected()
    {
        $vendor = $this->vendor();
        $bill = $this->bill($vendor);

        $this->pay($vendor, '2000', [['bill_id' => $bill->id, 'amount' => '2000']])->assertSessionHasErrors('allocations.0.amount');
        $this->assertSame(0, VendorPayment::count());
    }

    public function test_amount_must_match_what_is_applied()
    {
        $vendor = $this->vendor();
        $bill = $this->bill($vendor);

        $this->pay($vendor, '1000', [['bill_id' => $bill->id, 'amount' => '500']])->assertSessionHasErrors('amount');
    }

    public function test_another_vendors_bill_cannot_be_paid()
    {
        $bill = $this->bill($this->vendor('33'));
        $other = $this->vendor('29');

        $this->pay($other, '100', [['bill_id' => $bill->id, 'amount' => '100']])->assertSessionHasErrors('allocations.0.amount');
    }

    public function test_deleting_a_payment_reopens_the_bill_and_a_paid_bill_is_locked()
    {
        $vendor = $this->vendor();
        $bill = $this->bill($vendor);
        $this->pay($vendor, '1180', [['bill_id' => $bill->id, 'amount' => '1180']]);

        $this->get(route('bills.edit', $bill))->assertRedirect(route('bills.show', $bill));
        $this->delete(route('bills.destroy', $bill))->assertSessionHas('error');

        $this->delete(route('vendor-payments.destroy', VendorPayment::first()));
        $this->assertSame(Bill::OPEN, $bill->fresh()->status);
        $this->assertSame('1180.00', $bill->fresh()->balance_due);
    }

    public function test_expense_including_gst_is_split_for_a_local_vendor()
    {
        Storage::fake('local');
        $category = ExpenseCategory::where('name', 'Fuel')->first();

        $this->post('/expenses', [
            'expense_date' => today()->toDateString(),
            'expense_category_id' => $category->id,
            'amount' => '1180',
            'tax_rate_id' => $this->rateId(18),
            'amount_includes_tax' => true,
            'contact_id' => $this->vendor('33')->id,
            'receipt' => UploadedFile::fake()->image('receipt.png'),
        ])->assertSessionHasNoErrors();

        $expense = Expense::first();
        $this->assertSame('1000.00', $expense->taxable_amount);
        $this->assertSame('90.00', $expense->cgst_amount);
        $this->assertSame('90.00', $expense->sgst_amount);
        $this->assertSame('1180.00', $expense->total);
        $this->assertSame('receipt.png', $expense->receipt_name);
        $this->get(route('expenses.receipt', $expense))->assertOk();
    }

    public function test_expense_before_gst_from_another_state_adds_igst()
    {
        $this->post('/expenses', [
            'expense_date' => today()->toDateString(),
            'expense_category_id' => ExpenseCategory::value('id'),
            'amount' => '1000',
            'tax_rate_id' => $this->rateId(18),
            'amount_includes_tax' => false,
            'contact_id' => $this->vendor('29')->id,
        ])->assertSessionHasNoErrors();

        $expense = Expense::first();
        $this->assertTrue($expense->is_inter_state);
        $this->assertSame('180.00', $expense->igst_amount);
        $this->assertSame('1180.00', $expense->total);
    }

    public function test_expense_without_gst_and_editing_it()
    {
        $this->post('/expenses', [
            'expense_date' => today()->toDateString(),
            'expense_category_id' => ExpenseCategory::value('id'),
            'amount' => '500',
        ])->assertSessionHasNoErrors();
        $expense = Expense::first();
        $this->assertSame('500.00', $expense->total);
        $this->assertSame('0.00', $expense->cgst_amount);

        $this->post(route('expenses.update', $expense), [
            '_method' => 'put',
            'expense_date' => today()->toDateString(),
            'expense_category_id' => ExpenseCategory::value('id'),
            'amount' => '750.50',
        ])->assertSessionHasNoErrors();
        $this->assertSame('750.50', $expense->fresh()->total);
    }

    public function test_a_category_in_use_cannot_be_deleted()
    {
        $category = ExpenseCategory::first();
        $this->post('/expenses', ['expense_date' => today()->toDateString(), 'expense_category_id' => $category->id, 'amount' => '10']);

        $this->delete(route('expense-categories.destroy', $category))->assertSessionHas('error');
        $this->assertNotNull($category->fresh());
    }

    public function test_new_companies_get_default_expense_categories()
    {
        $this->assertSame(count(config('khataflow.default_expense_categories')), ExpenseCategory::count());
    }

    public function test_dashboard_shows_payables()
    {
        $this->bill($this->vendor());

        $this->get('/dashboard')->assertInertia(fn ($page) => $page
            ->where('stats.payables', '1180.00')
            ->where('stats.spentThisMonth', '1180.00'));
    }
}
