<?php

namespace Tests\Feature\Sales;

use App\Models\CreditNote;
use App\Models\Estimate;
use App\Models\Invoice;
use App\Models\PaymentMode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EstimatesAndCreditNotesTest extends TestCase
{
    use RefreshDatabase, SalesTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCompany();
    }

    private function estimatePayload($customer, array $overrides = []): array
    {
        $invoiceLike = $this->invoicePayload($customer);

        return array_merge([
            'contact_id' => $customer->id,
            'reference' => 'RFQ-7',
            'estimate_date' => today()->toDateString(),
            'expiry_date' => today()->addDays(15)->toDateString(),
            'place_of_supply_id' => $customer->place_of_supply_id,
            'lines' => $invoiceLike['lines'],
        ], $overrides);
    }

    /** A sent invoice for 2,360.00 (2 × 1,000 + 18% GST). */
    private function sentInvoice($customer): Invoice
    {
        $this->post('/invoices', $this->invoicePayload($customer));
        $invoice = Invoice::latest('id')->first();
        $this->post(route('invoices.mark-sent', $invoice));

        return $invoice->fresh();
    }

    private function creditPayload(Invoice $invoice, string $quantity = '1', array $overrides = []): array
    {
        return array_merge([
            'invoice_id' => $invoice->id,
            'credit_note_date' => today()->toDateString(),
            'reason' => 'sales_return',
            'lines' => [[
                'name' => 'Laptop (returned)',
                'hsn_sac' => '8471',
                'quantity' => $quantity,
                'rate' => '1000',
                'tax_preference' => 'taxable',
                'tax_rate_id' => $this->rateId(18),
            ]],
        ], $overrides);
    }

    public function test_estimate_is_numbered_and_taxed_like_an_invoice()
    {
        $this->post('/estimates', $this->estimatePayload($this->customer('29')))->assertSessionHasNoErrors();

        $estimate = Estimate::first();
        $fy = $this->admin->currentCompany->financialYear(today());
        $this->assertSame("EST-{$fy}/0001", $estimate->estimate_number);
        $this->assertSame(Estimate::DRAFT, $estimate->status);
        $this->assertTrue($estimate->is_inter_state);
        $this->assertSame('360.00', $estimate->igst_total);
        $this->assertSame('2360.00', $estimate->total);
    }

    public function test_estimate_status_changes_and_expiry_shows()
    {
        $this->post('/estimates', $this->estimatePayload($this->customer(), [
            'estimate_date' => today()->subDays(20)->toDateString(),
            'expiry_date' => today()->subDay()->toDateString(),
        ]));
        $estimate = Estimate::first();
        $this->assertSame('expired', $estimate->display_status);

        $this->post(route('estimates.status', $estimate), ['status' => 'accepted'])->assertSessionHasNoErrors();
        $this->assertSame(Estimate::ACCEPTED, $estimate->fresh()->status);
        $this->assertSame('accepted', $estimate->fresh()->display_status);

        $this->post(route('estimates.status', $estimate), ['status' => 'invoiced'])->assertSessionHasErrors('status');
    }

    public function test_converting_an_estimate_creates_a_draft_invoice_once()
    {
        $this->post('/estimates', $this->estimatePayload($this->customer()));
        $estimate = Estimate::first();

        $this->post(route('estimates.convert', $estimate))->assertRedirect();

        $invoice = Invoice::with('items')->first();
        $this->assertSame(Invoice::DRAFT, $invoice->status);
        $this->assertSame('2360.00', $invoice->total);
        $this->assertSame('Laptop', $invoice->items->first()->name);
        $this->assertSame(Estimate::INVOICED, $estimate->fresh()->status);
        $this->assertSame($invoice->id, $estimate->fresh()->invoice_id);

        // Converting again, editing or deleting an invoiced estimate is refused.
        $this->post(route('estimates.convert', $estimate));
        $this->assertSame(1, Invoice::count());
        $this->delete(route('estimates.destroy', $estimate))->assertSessionHas('error');
        $this->get(route('estimates.edit', $estimate))->assertRedirect(route('estimates.show', $estimate));
    }

    public function test_staff_can_create_estimates_but_not_convert_them()
    {
        $this->post('/estimates', $this->estimatePayload($this->customer()));
        $estimate = Estimate::first();
        $staff = $this->memberWithRole('Staff');

        $this->actingAs($staff)->get('/estimates')->assertOk();
        $this->actingAs($staff)->post(route('estimates.convert', $estimate))->assertForbidden();
    }

    public function test_estimate_pdf_renders()
    {
        $this->post('/estimates', $this->estimatePayload($this->customer()));

        $response = $this->get(route('estimates.pdf', Estimate::first()));
        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
    }

    public function test_credit_note_reduces_the_invoice_balance()
    {
        $invoice = $this->sentInvoice($this->customer());

        $this->post('/credit-notes', $this->creditPayload($invoice))->assertSessionHasNoErrors();

        $note = CreditNote::first();
        $fy = $this->admin->currentCompany->financialYear(today());
        $this->assertSame("CN-{$fy}/0001", $note->credit_note_number);
        $this->assertSame('1180.00', $note->total);
        $this->assertSame('90.00', $note->cgst_total);

        $invoice->refresh();
        $this->assertSame('1180.00', $invoice->credits_applied);
        $this->assertSame('1180.00', $invoice->balance_due);
        $this->assertSame(Invoice::PARTIALLY_PAID, $invoice->status);
        $this->assertFalse($invoice->isEditable());
    }

    public function test_credit_note_follows_the_invoice_tax_treatment()
    {
        $invoice = $this->sentInvoice($this->customer('29'));

        $this->post('/credit-notes', $this->creditPayload($invoice))->assertSessionHasNoErrors();

        $note = CreditNote::first();
        $this->assertTrue($note->is_inter_state);
        $this->assertSame('180.00', $note->igst_total);
        $this->assertSame($invoice->place_of_supply_id, $note->place_of_supply_id);
    }

    public function test_credit_note_cannot_exceed_the_balance_due()
    {
        $invoice = $this->sentInvoice($this->customer());

        $this->post('/credit-notes', $this->creditPayload($invoice, '3'))->assertSessionHasErrors('lines');
        $this->assertSame(0, CreditNote::count());
    }

    public function test_full_credit_settles_the_invoice_and_payment_plus_credit_works_together()
    {
        $customer = $this->customer();
        $invoice = $this->sentInvoice($customer);

        $this->post('/payments', [
            'contact_id' => $customer->id,
            'payment_date' => today()->toDateString(),
            'payment_mode_id' => PaymentMode::value('id'),
            'amount' => '1180',
            'allocations' => [['invoice_id' => $invoice->id, 'amount' => '1180']],
        ])->assertSessionHasNoErrors();

        $this->post('/credit-notes', $this->creditPayload($invoice))->assertSessionHasNoErrors();

        $invoice->refresh();
        $this->assertSame(Invoice::PAID, $invoice->status);
        $this->assertSame('0.00', $invoice->balance_due);

        // No more credit on a settled invoice.
        $this->post('/credit-notes', $this->creditPayload($invoice))->assertSessionHasErrors('invoice_id');
    }

    public function test_draft_invoices_cannot_be_credited()
    {
        $this->post('/invoices', $this->invoicePayload($this->customer()));

        $this->post('/credit-notes', $this->creditPayload(Invoice::first()))->assertSessionHasErrors('invoice_id');
    }

    public function test_credit_note_cannot_predate_its_invoice()
    {
        $invoice = $this->sentInvoice($this->customer());

        $this->post('/credit-notes', $this->creditPayload($invoice, '1', ['credit_note_date' => today()->subDay()->toDateString()]))
            ->assertSessionHasErrors('credit_note_date');
    }

    public function test_deleting_a_credit_note_restores_the_balance_and_blocks_void_until_then()
    {
        $invoice = $this->sentInvoice($this->customer());
        $this->post('/credit-notes', $this->creditPayload($invoice));

        $this->post(route('invoices.void', $invoice))->assertSessionHas('error');
        $this->assertSame(Invoice::PARTIALLY_PAID, $invoice->fresh()->status);

        $this->delete(route('credit-notes.destroy', CreditNote::first()));
        $invoice->refresh();
        $this->assertSame(Invoice::SENT, $invoice->status);
        $this->assertSame('2360.00', $invoice->balance_due);
        $this->assertSame('0.00', $invoice->credits_applied);
    }

    public function test_credit_note_pdf_and_isolation()
    {
        $invoice = $this->sentInvoice($this->customer());
        $this->post('/credit-notes', $this->creditPayload($invoice));
        $note = CreditNote::first();

        $this->get(route('credit-notes.pdf', $note))->assertOk();

        $outsider = User::factory()->withCompany()->create();
        $this->actingAs($outsider)->get(route('credit-notes.show', $note))->assertNotFound();
        $this->actingAs($outsider)->post('/credit-notes', $this->creditPayload($invoice))->assertSessionHasErrors('invoice_id');
    }
}
