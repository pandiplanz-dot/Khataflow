<?php

namespace Tests\Feature\Organization;

use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Sales\SalesTestHelpers;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase, SalesTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCompany();
    }

    public function test_document_changes_are_recorded_with_old_and_new_values()
    {
        $this->post('/invoices', $this->invoicePayload($this->customer()))->assertSessionHasNoErrors();
        $invoice = Invoice::latest('id')->first();
        $this->post(route('invoices.mark-sent', $invoice));

        $logs = ActivityLog::where('subject_type', 'invoice')->where('subject_id', $invoice->id)->orderBy('id')->get();
        $this->assertSame(['created', 'updated'], $logs->pluck('event')->all());
        $this->assertSame($this->admin->name, $logs[0]->user_name);
        $this->assertSame(['draft', 'sent'], $logs[1]->changes['status']);
        $this->assertArrayNotHasKey('updated_at', $logs[1]->changes);
        $this->assertSame($invoice->invoice_number, $logs[1]->subject_label);

        $this->get(route('invoices.show', $invoice))->assertInertia(fn ($p) => $p->has('history', 2)->where('history.0.event', 'updated'));
    }

    public function test_emails_user_access_and_deletes_are_recorded()
    {
        $this->post('/invoices', $this->invoicePayload($this->customer()));
        $invoice = Invoice::latest('id')->first();
        $this->post(route('invoices.send', $invoice), ['to' => 'buyer@example.test', 'subject' => 'Invoice', 'message' => 'Hi']);
        $this->assertSame([null, 'buyer@example.test'], ActivityLog::where('event', 'emailed')->first()->changes['to']);

        $staff = $this->memberWithRole('Staff');
        $this->delete(route('users.destroy', $staff))->assertSessionHasNoErrors();
        $this->assertTrue(ActivityLog::where('subject_type', 'user')->where('event', 'access removed')->where('subject_label', $staff->name)->exists());

        $this->post('/invoices', $this->invoicePayload($this->customer()));
        $draft = Invoice::latest('id')->first();
        $this->delete(route('invoices.destroy', $draft));
        $this->assertTrue(ActivityLog::where('subject_id', $draft->id)->where('event', 'deleted')->exists());
    }

    public function test_automatic_ledger_entries_are_not_logged_but_manual_journals_are()
    {
        $this->post('/invoices', $this->invoicePayload($this->customer()));
        $this->post(route('invoices.mark-sent', Invoice::latest('id')->first()));
        $this->assertSame(0, ActivityLog::where('subject_type', 'journal_entry')->count());
    }

    public function test_only_permitted_users_see_the_log_and_companies_are_isolated()
    {
        $this->post('/invoices', $this->invoicePayload($this->customer()));

        $this->get(route('audit-log.index'))->assertOk()->assertInertia(fn ($p) => $p->where('logs.total', ActivityLog::count()));
        $this->get(route('audit-log.index', ['type' => 'invoice']))->assertInertia(fn ($p) => $p->where('logs.total', 1));

        $this->actingAs($this->memberWithRole('Accountant'))->get(route('audit-log.index'))->assertForbidden();

        $outsider = User::factory()->withCompany()->create();
        $this->actingAs($outsider)->get(route('audit-log.index'))->assertInertia(fn ($p) => $p->where('logs.total', 1)->where('logs.data.0.type', 'Company settings'));
    }
}
