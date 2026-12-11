<?php

namespace Tests\Feature\Sales;

use App\Mail\InvoiceMail;
use App\Models\Contact;
use App\Models\Invoice;
use App\Models\PaymentTerm;
use App\Models\RecurringInvoice;
use App\Models\User;
use App\Services\RecurringInvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RecurringInvoicesTest extends TestCase
{
    use RefreshDatabase, SalesTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCompany();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function payload(Contact $customer, array $overrides = []): array
    {
        $invoice = $this->invoicePayload($customer);

        return array_merge([
            'profile_name' => 'Office rent',
            'contact_id' => $customer->id,
            'repeat_every' => 1,
            'repeat_unit' => 'month',
            'start_date' => today()->toDateString(),
            'end_date' => null,
            'after_create' => 'sent',
            'payment_term_id' => null,
            'place_of_supply_id' => $customer->place_of_supply_id,
            'lines' => $invoice['lines'],
        ], $overrides);
    }

    private function runJob(string $date): array
    {
        // The job runs with no one signed in.
        auth()->logout();

        return app(RecurringInvoiceService::class)->runDue(Carbon::parse($date));
    }

    public function test_profile_is_created_with_its_amount_and_first_date()
    {
        $this->post(route('recurring-invoices.store'), $this->payload($this->customer()))->assertSessionHasNoErrors();

        $profile = RecurringInvoice::firstOrFail();
        $this->assertSame('2360.00', $profile->total);
        $this->assertSame(today()->toDateString(), $profile->next_run_date->toDateString());
        $this->assertCount(1, $profile->items);

        $this->post(route('recurring-invoices.store'), $this->payload($this->customer(), ['start_date' => today()->subDay()->toDateString(), 'profile_name' => 'Back'])
        )->assertSessionHasErrors('start_date');
        $this->post(route('recurring-invoices.store'), $this->payload($this->customer()))->assertSessionHasErrors('profile_name');
    }

    public function test_due_profiles_create_numbered_invoices_and_move_to_the_next_date()
    {
        $term = PaymentTerm::where('days', 15)->firstOrFail();
        $this->post(route('recurring-invoices.store'), $this->payload($this->customer(), ['payment_term_id' => $term->id]));
        $profile = RecurringInvoice::firstOrFail();

        $this->assertSame(['created' => 1, 'failed' => 0], $this->runJob(today()->toDateString()));
        $this->assertSame(['created' => 0, 'failed' => 0], $this->runJob(today()->toDateString())); // nothing twice

        $invoice = Invoice::withoutGlobalScope('company')->firstOrFail();
        $this->assertSame($profile->id, $invoice->recurring_invoice_id);
        $this->assertSame(Invoice::SENT, $invoice->status);
        $this->assertSame($this->admin->current_company_id, $invoice->company_id);
        $this->assertSame('2360.00', $invoice->total);
        $this->assertSame(today()->addDays(15)->toDateString(), $invoice->due_date->toDateString());
        $this->assertStringStartsWith('INV-', $invoice->invoice_number);

        $profile->refresh();
        $this->assertSame(1, $profile->occurrences);
        $this->assertSame(today()->addMonthNoOverflow()->toDateString(), $profile->next_run_date->toDateString());

        // Posted to the ledger like any sent invoice.
        $this->assertTrue(\DB::table('journal_entries')->where('source_type', 'invoice')->where('source_id', $invoice->id)->exists());
    }

    public function test_missed_runs_catch_up_and_month_ends_do_not_drift()
    {
        Carbon::setTestNow('2027-01-31');
        $this->post(route('recurring-invoices.store'), $this->payload($this->customer(), ['start_date' => '2027-01-31', 'after_create' => 'draft']));

        $this->assertSame(['created' => 3, 'failed' => 0], $this->runJob('2027-03-31'));

        $dates = Invoice::withoutGlobalScope('company')->orderBy('invoice_date')->pluck('invoice_date')->map->toDateString()->all();
        $this->assertSame(['2027-01-31', '2027-02-28', '2027-03-31'], $dates);
        $this->assertSame('2027-04-30', RecurringInvoice::first()->next_run_date->toDateString());
        $this->assertSame([Invoice::DRAFT], Invoice::withoutGlobalScope('company')->distinct()->pluck('status')->all());
    }

    public function test_profile_completes_at_its_end_date()
    {
        $this->post(route('recurring-invoices.store'), $this->payload($this->customer(), [
            'repeat_unit' => 'week', 'end_date' => today()->addDays(10)->toDateString(),
        ]));

        $this->runJob(today()->addDays(30)->toDateString());

        $profile = RecurringInvoice::first();
        $this->assertSame(2, Invoice::withoutGlobalScope('company')->count()); // day 0 and day 7
        $this->assertSame(RecurringInvoice::COMPLETED, $profile->status);
        $this->assertNull($profile->next_run_date);
    }

    public function test_pause_skips_runs_and_resume_does_not_back_date()
    {
        $this->post(route('recurring-invoices.store'), $this->payload($this->customer(), ['repeat_unit' => 'week']));
        $profile = RecurringInvoice::first();

        $this->post(route('recurring-invoices.status', $profile), ['action' => 'pause']);
        $this->assertSame(['created' => 0, 'failed' => 0], $this->runJob(today()->addDays(20)->toDateString()));

        Carbon::setTestNow(today()->addDays(20));
        $this->actingAs($this->admin)->post(route('recurring-invoices.status', $profile), ['action' => 'resume']);
        $profile->refresh();
        $this->assertSame(RecurringInvoice::ACTIVE, $profile->status);
        $this->assertTrue($profile->next_run_date->gte(today()));

        $this->actingAs($this->admin)->post(route('recurring-invoices.status', $profile), ['action' => 'stop']);
        $this->assertSame(RecurringInvoice::STOPPED, $profile->fresh()->status);
        $this->actingAs($this->admin)->get(route('recurring-invoices.edit', $profile))->assertRedirect();
    }

    public function test_email_option_sends_the_invoice_to_the_customer()
    {
        Mail::fake();
        $customer = $this->customer('33', ['email' => 'accounts@buyer.test']);
        $this->post(route('recurring-invoices.store'), $this->payload($customer, ['after_create' => 'email']));

        $this->runJob(today()->toDateString());

        Mail::assertSent(InvoiceMail::class, fn ($mail) => $mail->hasTo('accounts@buyer.test'));
    }

    public function test_a_broken_profile_records_the_error_and_others_still_run()
    {
        $this->post(route('recurring-invoices.store'), $this->payload($this->customer()));
        $this->post(route('recurring-invoices.store'), $this->payload($this->customer(), ['profile_name' => 'Second']));
        // Simulate a tax rate removed after the profile was saved.
        \DB::table('recurring_invoice_items')->where('recurring_invoice_id', RecurringInvoice::where('profile_name', 'Office rent')->value('id'))
            ->update(['tax_rate_id' => null]);

        $this->assertSame(['created' => 1, 'failed' => 1], $this->runJob(today()->toDateString()));
        $this->assertNotNull(RecurringInvoice::where('profile_name', 'Office rent')->value('last_error'));
    }

    public function test_profiles_with_invoices_cannot_be_deleted_and_access_is_checked()
    {
        $this->post(route('recurring-invoices.store'), $this->payload($this->customer()));
        $profile = RecurringInvoice::first();
        $this->runJob(today()->toDateString());

        $this->actingAs($this->admin)->delete(route('recurring-invoices.destroy', $profile))->assertSessionHas('error');
        $this->assertTrue(RecurringInvoice::whereKey($profile->id)->exists());

        $this->actingAs($this->memberWithRole('Staff'))->get(route('recurring-invoices.show', $profile))->assertOk();
        $this->actingAs(User::factory()->withCompany()->create())->get(route('recurring-invoices.show', $profile))->assertNotFound();
    }
}
