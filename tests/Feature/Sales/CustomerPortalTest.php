<?php

namespace Tests\Feature\Sales;

use App\Mail\InvoiceMail;
use App\Models\ActivityLog;
use App\Models\Contact;
use App\Models\Estimate;
use App\Models\Invoice;
use App\Models\User;
use App\Services\CustomerPortal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CustomerPortalTest extends TestCase
{
    use RefreshDatabase, SalesTestHelpers;

    private Contact $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCompany();
        $this->buyer = $this->customer('33', ['email' => 'buyer@example.test']);
    }

    private function sentInvoice(Contact $customer, bool $send = true): Invoice
    {
        $this->post('/invoices', $this->invoicePayload($customer))->assertSessionHasNoErrors();
        $invoice = Invoice::latest('id')->first();
        if ($send) {
            $this->post(route('invoices.mark-sent', $invoice));
        }

        return $invoice->fresh();
    }

    private function sentEstimate(Contact $customer, array $overrides = []): Estimate
    {
        $this->post('/estimates', array_merge([
            'contact_id' => $customer->id,
            'estimate_date' => today()->toDateString(),
            'expiry_date' => today()->addDays(15)->toDateString(),
            'place_of_supply_id' => $customer->place_of_supply_id,
            'lines' => $this->invoicePayload($customer)['lines'],
        ], $overrides))->assertSessionHasNoErrors();
        $estimate = Estimate::latest('id')->first();
        $this->post(route('estimates.status', $estimate), ['status' => 'sent']);

        return $estimate->fresh();
    }

    private function token(): string
    {
        $this->post(route('customers.portal.store', $this->buyer))->assertSessionHasNoErrors();

        return $this->buyer->fresh()->portal_token;
    }

    public function test_staff_turn_the_portal_on_and_the_link_is_stored_safely()
    {
        $token = $this->token();
        $buyer = $this->buyer->fresh();

        $this->assertSame(48, strlen($token));
        $this->assertSame(hash('sha256', $token), $buyer->portal_token_hash);
        // Encrypted at rest, and never sent to the browser with the contact.
        $this->assertNotSame($token, \DB::table('contacts')->where('id', $buyer->id)->value('portal_token'));
        $this->assertArrayNotHasKey('portal_token', $buyer->toArray());

        $this->get(route('customers.edit', $buyer))->assertInertia(fn ($p) => $p->where('portal.url', route('portal.show', $token)));
        $this->assertTrue(ActivityLog::where('event', 'portal turned on')->exists());
    }

    public function test_customer_sees_only_their_issued_documents_without_logging_in()
    {
        $issued = $this->sentInvoice($this->buyer);
        $draft = $this->sentInvoice($this->buyer, send: false);
        $other = $this->sentInvoice($this->customer('33'));
        $token = $this->token();

        auth()->logout();
        $response = $this->get(route('portal.show', $token))->assertOk();
        $response->assertHeader('Referrer-Policy', 'no-referrer');
        $response->assertInertia(fn ($p) => $p->component('portal/show')
            ->has('invoices', 1)
            ->where('invoices.0.id', $issued->id)
            ->where('summary.outstanding', '2360.00')
            ->where('customer.display_name', $this->buyer->display_name));

        $this->get(route('portal.invoices.pdf', [$token, $issued->id]))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('portal.invoices.pdf', [$token, $draft->id]))->assertNotFound();
        $this->get(route('portal.invoices.pdf', [$token, $other->id]))->assertNotFound();
        $this->assertNotNull($this->buyer->fresh()->portal_last_viewed_at);
    }

    public function test_wrong_replaced_or_disabled_links_do_not_work()
    {
        $old = $this->token();
        $this->get(route('portal.show', str_repeat('x', 48)))->assertNotFound();
        $this->get(route('portal.show', 'short'))->assertNotFound();

        $new = $this->token(); // replaced
        $this->get(route('portal.show', $old))->assertNotFound();
        $this->get(route('portal.show', $new))->assertOk();

        $this->delete(route('customers.portal.destroy', $this->buyer))->assertSessionHasNoErrors();
        $this->get(route('portal.show', $new))->assertNotFound();
    }

    public function test_signed_in_staff_of_another_company_see_the_same_portal()
    {
        $this->sentInvoice($this->buyer);
        $token = $this->token();

        $this->actingAs(User::factory()->withCompany()->create())
            ->get(route('portal.show', $token))
            ->assertInertia(fn ($p) => $p->has('invoices', 1));
    }

    public function test_customer_can_accept_a_sent_estimate_but_not_twice_or_after_expiry()
    {
        $estimate = $this->sentEstimate($this->buyer);
        $expired = $this->sentEstimate($this->buyer, ['estimate_date' => today()->subDays(20)->toDateString(), 'expiry_date' => today()->subDay()->toDateString()]);
        $token = $this->token();
        auth()->logout();

        $this->post(route('portal.estimates.respond', [$token, $estimate->id]), ['action' => 'accept'])->assertSessionHas('success');
        $this->assertSame(Estimate::ACCEPTED, $estimate->fresh()->status);
        $log = ActivityLog::withoutGlobalScope('company')->where('subject_type', 'estimate')->where('event', 'updated')->latest('id')->first();
        $this->assertSame("{$this->buyer->display_name} (portal)", $log->user_name);

        $this->post(route('portal.estimates.respond', [$token, $estimate->id]), ['action' => 'decline'])->assertSessionHas('error');
        $this->post(route('portal.estimates.respond', [$token, $expired->id]), ['action' => 'accept'])->assertSessionHas('error');
        $this->assertSame(Estimate::SENT, $expired->fresh()->status);
    }

    public function test_invoice_emails_include_the_portal_link_when_it_is_on()
    {
        Mail::fake();
        $invoice = $this->sentInvoice($this->buyer);
        $token = $this->token();

        $this->post(route('invoices.send', $invoice), ['to' => 'buyer@example.test', 'subject' => 'Invoice', 'message' => 'Hi']);

        Mail::assertSent(InvoiceMail::class, fn (InvoiceMail $m) => str_contains($m->render(), route('portal.show', $token)));
    }

    public function test_only_customers_with_edit_access_can_manage_the_portal()
    {
        $vendor = $this->customer('33', ['type' => Contact::VENDOR]);
        $this->post(route('customers.portal.store', $vendor))->assertNotFound();

        $this->actingAs($this->memberWithRole('Staff'))->post(route('customers.portal.store', $this->buyer))->assertForbidden();
        $this->assertNull(app(CustomerPortal::class)->find('nothing'));
    }
}
