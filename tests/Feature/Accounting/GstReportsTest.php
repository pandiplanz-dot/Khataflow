<?php

namespace Tests\Feature\Accounting;

use App\Models\Contact;
use App\Models\ExpenseCategory;
use App\Models\Invoice;
use App\Models\PaymentMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Sales\SalesTestHelpers;
use Tests\TestCase;

class GstReportsTest extends TestCase
{
    use RefreshDatabase, SalesTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCompany();
    }

    /** Issue an invoice of $quantity × $rate at 18% to the customer. */
    private function issue(Contact $customer, string $rate = '1000', int $quantity = 2, array $overrides = []): Invoice
    {
        $payload = $this->invoicePayload($customer, $overrides);
        $payload['lines'][0]['rate'] = $rate;
        $payload['lines'][0]['quantity'] = $quantity;
        $this->post('/invoices', $payload)->assertSessionHasNoErrors();
        $invoice = Invoice::latest('id')->first();
        $this->post(route('invoices.mark-sent', $invoice));

        return $invoice->fresh();
    }

    private function thisMonth(string $route = 'reports.gst'): string
    {
        return route($route, ['preset' => 'this_month']);
    }

    public function test_invoices_are_grouped_into_gstr1_sections()
    {
        $this->issue($this->customer('33', ['gst_treatment' => 'registered', 'gstin' => '33AAACR1234A1Z5']));   // B2B
        $this->issue($this->customer('29'), '60000');                                                          // B2C large: inter-state 1,41,600
        $this->issue($this->customer('29'));                                                                   // B2C small, inter-state
        $this->issue($this->customer('33'));                                                                   // B2C small, intra-state
        $this->issue($this->customer('33', ['gst_treatment' => 'overseas', 'place_of_supply_id' => null]), '500', 1, ['place_of_supply_id' => null]);
        $this->post('/invoices', $this->invoicePayload($this->customer('33'))); // a draft: left out

        $this->get($this->thisMonth())->assertOk()->assertInertia(fn ($p) => $p
            ->has('gstr1.b2b', 1)
            ->where('gstr1.b2b.0.gstin', '33AAACR1234A1Z5')
            ->where('gstr1.b2b.0.cgst', '180.00')
            ->has('gstr1.b2cl', 1)
            ->where('gstr1.b2cl.0.igst', '21600.00')
            ->has('gstr1.b2cs', 2)
            ->has('gstr1.exports', 1)
            ->where('gstr1.totals.count', 5)
            ->has('gstr1.hsn', 1)
            ->where('gstr1.hsn.0.hsn', '8471')
            ->where('gstr1.hsn.0.quantity', '9'));
    }

    public function test_gstr3b_nets_credit_notes_and_input_tax_credit()
    {
        $invoice = $this->issue($this->customer('33'), '10000', 1); // 10,000 + 900 CGST + 900 SGST
        $this->post('/credit-notes', [
            'invoice_id' => $invoice->id,
            'credit_note_date' => today()->toDateString(),
            'reason' => 'post_sale_discount',
            'lines' => [['name' => 'Discount', 'quantity' => 1, 'rate' => '1000', 'tax_preference' => 'taxable', 'tax_rate_id' => $this->rateId(18)]],
        ])->assertSessionHasNoErrors();

        $vendor = $this->customer('33', ['type' => Contact::VENDOR, 'gst_treatment' => 'registered', 'gstin' => '33AAACV1234A1Z5']);
        $this->post('/bills', [
            'contact_id' => $vendor->id, 'bill_number' => 'V-1',
            'bill_date' => today()->toDateString(), 'due_date' => today()->toDateString(),
            'source_of_supply_id' => $vendor->place_of_supply_id,
            'lines' => [['name' => 'Stock', 'quantity' => 1, 'rate' => '5000', 'tax_preference' => 'taxable', 'tax_rate_id' => $this->rateId(18)]],
        ])->assertSessionHasNoErrors();
        $this->post('/expenses', [
            'expense_date' => today()->toDateString(),
            'expense_category_id' => ExpenseCategory::value('id'),
            'payment_mode_id' => PaymentMode::value('id'),
            'amount' => '1000', 'tax_rate_id' => $this->rateId(18), 'amount_includes_tax' => false,
        ])->assertSessionHasNoErrors();

        // Output CGST 900 − 90 = 810; ITC 450 (bill) + 90 (expense) = 540; payable 270 each for CGST and SGST.
        $this->get($this->thisMonth())->assertOk()->assertInertia(fn ($p) => $p
            ->where('gstr3b.outward.0.taxable', '9000.00')
            ->where('gstr3b.outward.0.cgst', '810.00')
            ->where('gstr3b.tax.1.head', 'CGST')
            ->where('gstr3b.tax.1.itc', '540.00')
            ->where('gstr3b.tax.1.payable', '270.00')
            ->where('gstr3b.totalPayable', '540.00'));
    }

    public function test_gstr1_section_downloads_as_csv()
    {
        $this->issue($this->customer('33', ['gst_treatment' => 'registered', 'gstin' => '33AAACR1234A1Z5', 'company_name' => '=HYPERLINK("x")']));

        $response = $this->get(route('reports.gst', ['preset' => 'this_month', 'export' => 'b2b']));
        $response->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString('Number,Date,Name,Gstin', strtok($csv, "\n"));
        $this->assertStringContainsString('33AAACR1234A1Z5', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv); // formula neutralised
    }

    public function test_ageing_buckets_by_days_overdue()
    {
        $customer = $this->customer('33');
        $this->issue($customer, '1000', 1, ['invoice_date' => today()->subDays(70)->toDateString(), 'due_date' => today()->subDays(60)->toDateString()]);
        $this->issue($customer, '1000', 1, ['due_date' => today()->addDays(5)->toDateString()]);
        $this->issue($customer, '1000', 1, ['invoice_date' => today()->subDays(30)->toDateString(), 'due_date' => today()->subDays(10)->toDateString()]);

        $this->get(route('reports.ageing', 'receivables'))->assertOk()->assertInertia(fn ($p) => $p
            ->has('report.rows', 1)
            ->where('report.rows.0.count', 3)
            ->where('report.totals.current', '1180.00')
            ->where('report.totals.d1_15', '1180.00')
            ->where('report.totals.d45_plus', '1180.00')
            ->where('report.totals.total', '3540.00'));

        $this->get(route('reports.ageing', 'payables'))->assertOk()->assertInertia(fn ($p) => $p->has('report.rows', 0));
        $this->get('/reports/ageing/other')->assertNotFound();
    }
}
