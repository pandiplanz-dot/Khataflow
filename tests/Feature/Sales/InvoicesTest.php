<?php

namespace Tests\Feature\Sales;

use App\Mail\InvoiceMail;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class InvoicesTest extends TestCase
{
    use RefreshDatabase, SalesTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCompany();
    }

    private function fy(): string
    {
        return $this->admin->currentCompany->financialYear(today());
    }

    public function test_intra_state_invoice_gets_cgst_sgst_and_the_next_number()
    {
        $customer = $this->customer('33');
        $this->get('/invoices/create')->assertOk()->assertInertia(fn ($p) => $p->where('nextNumber', "INV-{$this->fy()}/0001"));

        $response = $this->post('/invoices', $this->invoicePayload($customer));
        $invoice = Invoice::with('items')->firstOrFail();
        $response->assertRedirect(route('invoices.show', $invoice));

        $this->assertSame("INV-{$this->fy()}/0001", $invoice->invoice_number);
        $this->assertSame(Invoice::DRAFT, $invoice->status);
        $this->assertFalse($invoice->is_inter_state);
        $this->assertSame('2000.00', $invoice->subtotal);
        $this->assertSame('180.00', $invoice->cgst_total);
        $this->assertSame('180.00', $invoice->sgst_total);
        $this->assertSame('2360.00', $invoice->total);
        $this->assertSame('2360.00', $invoice->balance_due);
        // Snapshot of the customer and the line's rate.
        $this->assertSame('Customer 33', $invoice->customer_name);
        $this->assertStringContainsString('1 Main Road', $invoice->billing_address);
        $this->assertSame('18.00', $invoice->items[0]->tax_rate);

        $this->post('/invoices', $this->invoicePayload($customer));
        $this->assertTrue(Invoice::where('invoice_number', "INV-{$this->fy()}/0002")->exists());
    }

    public function test_inter_state_and_sez_customers_are_charged_igst()
    {
        $this->post('/invoices', $this->invoicePayload($this->customer('29')))->assertSessionHasNoErrors();
        $this->post('/invoices', $this->invoicePayload($this->customer('33', ['gst_treatment' => 'sez', 'gstin' => '33AAAAA1111A1Z5'])))->assertSessionHasNoErrors();

        foreach (Invoice::all() as $invoice) {
            $this->assertTrue($invoice->is_inter_state);
            $this->assertSame('360.00', $invoice->igst_total);
            $this->assertSame('0.00', $invoice->cgst_total);
        }
    }

    public function test_company_without_gstin_issues_a_bill_of_supply()
    {
        $this->admin->currentCompany->update(['gstin' => null]);
        $this->post('/invoices', $this->invoicePayload($this->customer()))->assertSessionHasNoErrors();

        $invoice = Invoice::firstOrFail();
        $this->assertFalse($invoice->charges_tax);
        $this->assertSame('2000.00', $invoice->total);
    }

    public function test_numbering_follows_the_invoice_dates_financial_year()
    {
        $date = today()->month(3)->day(15); // March belongs to the previous April–March year
        $this->post('/invoices', $this->invoicePayload($this->customer(), [
            'invoice_date' => $date->toDateString(),
            'due_date' => $date->toDateString(),
        ]))->assertSessionHasNoErrors();

        $fy = ($date->year - 1).'-'.substr((string) $date->year, -2);
        $this->assertSame("INV-{$fy}/0001", Invoice::value('invoice_number'));
    }

    public function test_custom_numbers_must_be_unique_and_are_skipped_by_the_series()
    {
        $customer = $this->customer();
        $custom = "INV-{$this->fy()}/0001";
        $this->post('/invoices', $this->invoicePayload($customer, ['auto_number' => false, 'invoice_number' => $custom]))->assertSessionHasNoErrors();
        $this->post('/invoices', $this->invoicePayload($customer, ['auto_number' => false, 'invoice_number' => $custom]))->assertSessionHasErrors('invoice_number');

        // The series skips the number typed by hand.
        $this->post('/invoices', $this->invoicePayload($customer));
        $this->assertTrue(Invoice::where('invoice_number', "INV-{$this->fy()}/0002")->exists());
    }

    public function test_invoice_validation()
    {
        $customer = $this->customer();

        $this->post('/invoices', $this->invoicePayload($customer, ['lines' => []]))->assertSessionHasErrors('lines');
        $this->post('/invoices', $this->invoicePayload($customer, ['due_date' => today()->subDay()->toDateString()]))->assertSessionHasErrors('due_date');
        $this->post('/invoices', $this->invoicePayload($customer, ['place_of_supply_id' => null]))->assertSessionHasErrors('place_of_supply_id');

        $payload = $this->invoicePayload($customer);
        $payload['lines'][0]['tax_rate_id'] = null;
        $payload['lines'][0]['quantity'] = 0;
        $this->post('/invoices', $payload)->assertSessionHasErrors(['lines.0.tax_rate_id', 'lines.0.quantity']);

        // A vendor is not a customer.
        $vendor = $this->customer('33', ['type' => 'vendor']);
        $this->post('/invoices', $this->invoicePayload($vendor))->assertSessionHasErrors('contact_id');
        $this->assertSame(0, Invoice::count());
    }

    public function test_lifecycle_edit_send_void_and_delete()
    {
        Mail::fake();
        $customer = $this->customer();
        $this->post('/invoices', $this->invoicePayload($customer));
        $draft = Invoice::firstOrFail();

        $this->get(route('invoices.show', $draft))->assertOk();
        $payload = $this->invoicePayload($customer, ['auto_number' => false, 'invoice_number' => $draft->invoice_number]);
        $payload['lines'][0]['quantity'] = 5;
        $this->put(route('invoices.update', $draft), $payload)->assertRedirect(route('invoices.show', $draft));
        $this->assertSame('5900.00', $draft->fresh()->total);

        $this->post(route('invoices.send', $draft), ['to' => 'a@b.test', 'subject' => 'Invoice', 'message' => 'Hi'])->assertSessionHas('success');
        Mail::assertSent(InvoiceMail::class, fn ($m) => $m->hasTo('a@b.test'));
        $this->assertSame(Invoice::SENT, $draft->fresh()->status);

        // A sent invoice is voided, not deleted.
        $this->delete(route('invoices.destroy', $draft))->assertSessionHas('error');
        $this->post(route('invoices.void', $draft))->assertSessionHas('success');
        $this->assertSame(Invoice::VOID, $draft->fresh()->status);
        $this->assertSame('0.00', $draft->fresh()->balance_due);
        $this->get(route('invoices.edit', $draft))->assertRedirect(route('invoices.show', $draft));

        $this->post('/invoices', $this->invoicePayload($customer));
        $second = Invoice::latest('id')->first();
        $this->post(route('invoices.mark-sent', $second));
        $this->assertSame(Invoice::SENT, $second->fresh()->status);

        $this->post('/invoices', $this->invoicePayload($customer));
        $third = Invoice::latest('id')->first();
        $this->delete(route('invoices.destroy', $third))->assertRedirect(route('invoices.index'));
        $this->assertModelMissing($third);
    }

    public function test_pdf_is_generated()
    {
        $this->post('/invoices', $this->invoicePayload($this->customer()));
        $invoice = Invoice::firstOrFail();

        $response = $this->get(route('invoices.pdf', $invoice));
        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_index_filters_by_status()
    {
        $customer = $this->customer();
        $companyId = $this->admin->current_company_id;
        Invoice::factory()->create(['company_id' => $companyId, 'contact_id' => $customer->id, 'status' => 'draft']);
        Invoice::factory()->create(['company_id' => $companyId, 'contact_id' => $customer->id, 'due_date' => today()->subDays(3), 'invoice_date' => today()->subDays(33)]);
        Invoice::factory()->create(['company_id' => $companyId, 'contact_id' => $customer->id, 'status' => 'paid', 'balance_due' => 0]);

        $this->get('/invoices')->assertInertia(fn ($p) => $p->where('invoices.total', 3)->where('summary.overdue', '1000.00'));
        $this->get('/invoices?status=overdue')->assertInertia(fn ($p) => $p->where('invoices.total', 1)->where('invoices.data.0.display_status', 'overdue'));
        $this->get('/invoices?status=draft')->assertInertia(fn ($p) => $p->where('invoices.total', 1));
    }

    public function test_invoices_of_another_company_are_not_reachable()
    {
        $other = User::factory()->withCompany()->create();
        $foreign = Invoice::factory()->create(['company_id' => $other->current_company_id, 'contact_id' => $this->customer()->id]);

        $this->get(route('invoices.show', $foreign->id))->assertNotFound();
        $this->get(route('invoices.pdf', $foreign->id))->assertNotFound();
        $this->post(route('invoices.void', $foreign->id))->assertNotFound();
    }

    public function test_staff_can_create_but_not_edit_send_or_delete()
    {
        $customer = $this->customer();
        $this->post('/invoices', $this->invoicePayload($customer));
        $invoice = Invoice::firstOrFail();

        $this->actingAs($this->memberWithRole('Staff'));
        $this->post('/invoices', $this->invoicePayload($customer))->assertSessionHasNoErrors();
        $this->get(route('invoices.edit', $invoice))->assertForbidden();
        $this->post(route('invoices.send', $invoice), ['to' => 'a@b.test', 'subject' => 'x', 'message' => 'y'])->assertForbidden();
        $this->delete(route('invoices.destroy', $invoice))->assertForbidden();
    }
}
