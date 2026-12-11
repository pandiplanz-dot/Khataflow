<?php

namespace Tests\Feature\Sales;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentMode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PaymentsTest extends TestCase
{
    use RefreshDatabase, SalesTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCompany();
    }

    /** A sent invoice for 2,360.00 (2 × 1,000 + 18% GST). */
    private function sentInvoice($customer): Invoice
    {
        $this->post('/invoices', $this->invoicePayload($customer));
        $invoice = Invoice::latest('id')->first();
        $this->post(route('invoices.mark-sent', $invoice));

        return $invoice->fresh();
    }

    private function pay($customer, string $amount, array $allocations): TestResponse
    {
        return $this->post('/payments', [
            'contact_id' => $customer->id,
            'payment_date' => today()->toDateString(),
            'payment_mode_id' => PaymentMode::where('name', 'UPI')->value('id'),
            'reference' => 'UTR123',
            'amount' => $amount,
            'allocations' => $allocations,
        ]);
    }

    public function test_partial_then_full_payment_updates_the_invoice()
    {
        $customer = $this->customer();
        $invoice = $this->sentInvoice($customer);

        $this->pay($customer, '1000', [['invoice_id' => $invoice->id, 'amount' => '1000']])->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->assertSame(Invoice::PARTIALLY_PAID, $invoice->status);
        $this->assertSame('1360.00', $invoice->balance_due);
        $fy = $this->admin->currentCompany->financialYear(today());
        $this->assertSame("PAY-{$fy}/0001", Payment::value('payment_number'));

        $this->pay($customer, '1360', [['invoice_id' => $invoice->id, 'amount' => '1360']])->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->assertSame(Invoice::PAID, $invoice->status);
        $this->assertSame('0.00', $invoice->balance_due);
        $this->assertFalse($invoice->isEditable());
    }

    public function test_one_payment_can_settle_several_invoices_and_deleting_it_reverts_them()
    {
        $customer = $this->customer();
        $first = $this->sentInvoice($customer);
        $second = $this->sentInvoice($customer);

        $this->pay($customer, '4720', [
            ['invoice_id' => $first->id, 'amount' => '2360'],
            ['invoice_id' => $second->id, 'amount' => '2360'],
        ])->assertSessionHasNoErrors();
        $this->assertSame(Invoice::PAID, $first->fresh()->status);
        $this->assertSame(Invoice::PAID, $second->fresh()->status);

        // A paid invoice cannot be voided while the payment exists.
        $this->post(route('invoices.void', $first))->assertSessionHas('error');

        $this->delete(route('payments.destroy', Payment::firstOrFail()))->assertSessionHas('success');
        $this->assertSame(Invoice::SENT, $first->fresh()->status);
        $this->assertSame('2360.00', $second->fresh()->balance_due);
    }

    public function test_payment_validation()
    {
        $customer = $this->customer();
        $invoice = $this->sentInvoice($customer);

        // Amount received must match what is applied.
        $this->pay($customer, '500', [['invoice_id' => $invoice->id, 'amount' => '400']])->assertSessionHasErrors('amount');
        // Cannot pay more than the balance.
        $this->pay($customer, '3000', [['invoice_id' => $invoice->id, 'amount' => '3000']])->assertSessionHasErrors('allocations.0.amount');
        // Not another customer's invoice.
        $otherCustomer = $this->customer('29');
        $this->pay($otherCustomer, '100', [['invoice_id' => $invoice->id, 'amount' => '100']])->assertSessionHasErrors('allocations.0.amount');
        // Not a draft.
        $this->post('/invoices', $this->invoicePayload($customer));
        $draft = Invoice::latest('id')->first();
        $this->pay($customer, '100', [['invoice_id' => $draft->id, 'amount' => '100']])->assertSessionHasErrors('allocations.0.amount');
        // Zero rows are ignored, leaving nothing applied.
        $this->pay($customer, '100', [['invoice_id' => $invoice->id, 'amount' => '0']])->assertSessionHasErrors('allocations');

        $this->assertSame(0, Payment::count());
    }

    public function test_payment_form_lists_only_customers_with_unpaid_invoices()
    {
        $customer = $this->customer();
        $invoice = $this->sentInvoice($customer);
        $this->customer('29'); // no invoices

        $this->get(route('payments.create', ['invoice' => $invoice->id]))->assertOk()->assertInertia(fn ($p) => $p
            ->has('customers', 1)
            ->where('preselected.invoice_id', $invoice->id));
    }

    public function test_payments_of_another_company_are_not_reachable()
    {
        $customer = $this->customer();
        $invoice = $this->sentInvoice($customer);
        $this->pay($customer, '100', [['invoice_id' => $invoice->id, 'amount' => '100']]);

        $this->actingAs(User::factory()->withCompany()->create());
        $this->delete(route('payments.destroy', Payment::withoutGlobalScopes()->first()->id))->assertNotFound();
        $this->get('/payments')->assertInertia(fn ($p) => $p->where('payments.total', 0));
    }
}
