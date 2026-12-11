<?php

namespace Tests\Feature\Sales;

use App\Mail\InvoiceMail;
use App\Models\Invoice;
use App\Models\PaymentMode;
use App\Models\ReminderRule;
use App\Services\PaymentReminders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PaymentRemindersTest extends TestCase
{
    use RefreshDatabase, SalesTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCompany();
        Mail::fake();
    }

    /** A sent invoice for 2,360 that fell due $daysAgo days ago. */
    private function overdueInvoice(int $daysAgo, ?string $email = 'pay@buyer.test'): Invoice
    {
        $customer = $this->customer('33', ['email' => $email]);
        $this->post('/invoices', $this->invoicePayload($customer, [
            'invoice_date' => today()->subDays($daysAgo + 30)->toDateString(),
            'due_date' => today()->subDays($daysAgo)->toDateString(),
        ]))->assertSessionHasNoErrors();
        $invoice = Invoice::latest('id')->first();
        $this->post(route('invoices.mark-sent', $invoice));

        return $invoice->fresh();
    }

    private function runJob(): array
    {
        return app(PaymentReminders::class)->runDue(today());
    }

    public function test_new_companies_get_default_reminders_switched_off()
    {
        $this->assertSame([-3, 1, 7, 15], ReminderRule::orderBy('days')->pluck('days')->all());
        $this->assertFalse(ReminderRule::where('is_active', true)->exists());

        $this->overdueInvoice(7);
        $this->assertSame(0, $this->runJob()['sent']);
        Mail::assertNothingSent();
    }

    public function test_active_rules_send_once_with_filled_in_message()
    {
        ReminderRule::where('days', 7)->update(['is_active' => true]);
        $invoice = $this->overdueInvoice(7);
        $this->overdueInvoice(3); // not due for this rule yet

        $this->assertSame(['sent' => 1, 'skipped' => 0, 'failed' => 0], $this->runJob());
        $this->assertSame(0, $this->runJob()['sent']); // not twice

        Mail::assertSent(InvoiceMail::class, fn ($m) => $m->hasTo('pay@buyer.test')
            && str_contains($m->mailSubject, $invoice->invoice_number)
            && str_contains($m->body, '₹2,360.00')
            && str_contains($m->body, '7 days overdue'));
        $this->assertTrue(\DB::table('activity_logs')->where('event', 'reminder sent')->where('subject_id', $invoice->id)->exists());
    }

    public function test_paid_and_email_less_invoices_are_not_reminded_and_missed_days_still_send()
    {
        ReminderRule::where('days', 1)->update(['is_active' => true]);

        $paid = $this->overdueInvoice(1);
        $this->post('/payments', [
            'contact_id' => $paid->contact_id, 'payment_date' => today()->toDateString(),
            'payment_mode_id' => PaymentMode::value('id'), 'amount' => '2360',
            'allocations' => [['invoice_id' => $paid->id, 'amount' => '2360']],
        ])->assertSessionHasNoErrors();

        $this->overdueInvoice(1, null);    // no email: skipped
        $this->overdueInvoice(3);          // job missed two days: still within grace
        $this->overdueInvoice(10);         // too late for the 1-day rule

        $this->assertSame(['sent' => 1, 'skipped' => 1, 'failed' => 0], $this->runJob());
    }

    public function test_reminder_can_be_sent_by_hand_from_the_invoice()
    {
        $invoice = $this->overdueInvoice(2);

        $this->get(route('invoices.show', $invoice))->assertInertia(fn ($p) => $p->where('reminder.subject', "Payment overdue: invoice {$invoice->invoice_number}"));

        $this->post(route('invoices.remind', $invoice), ['to' => 'pay@buyer.test', 'subject' => 'Gentle reminder', 'message' => 'Please pay'])
            ->assertSessionHasNoErrors();
        Mail::assertSent(InvoiceMail::class, fn ($m) => $m->mailSubject === 'Gentle reminder');

        $this->get(route('invoices.show', $invoice))->assertInertia(fn ($p) => $p->has('reminders', 1)->where('reminders.0.kind', 'Sent by '.$this->admin->name));

        // Not for drafts.
        $this->post('/invoices', $this->invoicePayload($this->customer()));
        $draft = Invoice::latest('id')->first();
        $this->post(route('invoices.remind', $draft), ['to' => 'a@b.test', 'subject' => 'x', 'message' => 'y'])->assertSessionHas('error');
    }

    public function test_rules_are_edited_from_settings()
    {
        $this->post(route('reminders.store'), ['when' => 'after', 'day_count' => 30, 'subject' => 'Very late', 'body' => 'Pay now', 'is_active' => true])
            ->assertSessionHasNoErrors();
        $this->assertTrue(ReminderRule::where('days', 30)->where('is_active', true)->exists());

        $this->post(route('reminders.store'), ['when' => 'after', 'day_count' => 7, 'subject' => 'x', 'body' => 'y'])->assertSessionHasErrors('days');
        $this->post(route('reminders.store'), ['when' => 'before', 'day_count' => 5, 'subject' => 'Soon', 'body' => 'y'])->assertSessionHasNoErrors();
        $this->assertTrue(ReminderRule::where('days', -5)->exists());

        $rule = ReminderRule::where('days', 1)->first();
        $this->put(route('reminders.update', $rule), ['is_active' => true])->assertSessionHasNoErrors();
        $this->assertTrue($rule->fresh()->is_active);

        $this->actingAs($this->memberWithRole('Accountant'))->get(route('reminders.index'))->assertForbidden();
    }
}
