<?php

namespace Tests\Feature\Sales;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardAndSettingsTest extends TestCase
{
    use RefreshDatabase, SalesTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCompany();
    }

    public function test_dashboard_shows_receivables_overdue_and_aging()
    {
        $customer = $this->customer();
        $companyId = $this->admin->current_company_id;
        Invoice::factory()->create(['company_id' => $companyId, 'contact_id' => $customer->id, 'total' => 5000, 'balance_due' => 5000]);
        Invoice::factory()->create(['company_id' => $companyId, 'contact_id' => $customer->id, 'total' => 2000, 'balance_due' => 2000,
            'invoice_date' => today()->subDays(40), 'due_date' => today()->subDays(20)]);
        Invoice::factory()->create(['company_id' => $companyId, 'contact_id' => $customer->id, 'status' => 'draft', 'total' => 999, 'balance_due' => 999]);

        $this->get('/dashboard')->assertOk()->assertInertia(fn ($p) => $p
            ->where('stats.receivables', '7000.00')
            ->where('stats.overdue', '2000.00')
            ->where('stats.overdueCount', 1)
            ->where('stats.aging.0.amount', 5000)
            ->where('stats.aging.2.amount', 2000)
            ->where('stats.topCustomers.0.balance', '7000.00')
            ->has('stats.monthly', 6));
    }

    public function test_series_settings_change_the_next_number()
    {
        $this->put(route('invoice-settings.update'), [
            'series' => [
                'invoice' => ['prefix' => 'KF/', 'padding' => 3, 'reset_yearly' => false],
                'payment' => ['prefix' => 'RCPT-', 'padding' => 4, 'reset_yearly' => true],
            ],
            'round_off_total' => false,
            'bank_account_number' => '123456789012',
            'bank_ifsc' => 'hdfc0001234',
            'upi_id' => 'shop@okhdfcbank',
        ])->assertSessionHasNoErrors();

        $this->assertSame('HDFC0001234', $this->admin->currentCompany->fresh()->bank_ifsc);
        $this->get('/invoices/create')->assertInertia(fn ($p) => $p->where('nextNumber', 'KF/001')->where('settings.round_off', false));

        $this->put(route('invoice-settings.update'), [
            'series' => ['invoice' => ['prefix' => 'A B', 'padding' => 3], 'payment' => ['prefix' => '', 'padding' => 9]],
            'bank_ifsc' => 'BAD',
        ])->assertSessionHasErrors(['series.invoice.prefix', 'series.payment.padding', 'bank_ifsc']);
    }

    public function test_payment_mode_in_use_cannot_be_deleted()
    {
        $this->get('/organization/payment-modes')->assertOk();
        $upi = PaymentMode::where('name', 'UPI')->firstOrFail();
        $customer = $this->customer();
        Payment::create(['company_id' => $this->admin->current_company_id, 'contact_id' => $customer->id, 'payment_number' => 'P1',
            'payment_date' => today(), 'payment_mode_id' => $upi->id, 'amount' => 10]);

        $this->delete(route('payment-modes.destroy', $upi))->assertSessionHas('error');
        $cheque = PaymentMode::where('name', 'Cheque')->firstOrFail();
        $this->delete(route('payment-modes.destroy', $cheque))->assertSessionHas('success');
        $this->post(route('payment-modes.store'), ['name' => 'UPI'])->assertSessionHasErrors('name');
    }
}
