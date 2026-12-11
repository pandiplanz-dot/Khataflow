<?php

namespace Tests\Feature\Purchases;

use App\Models\Bill;
use App\Models\Contact;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Sales\SalesTestHelpers;
use Tests\TestCase;

class BillsTest extends TestCase
{
    use RefreshDatabase, SalesTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCompany();
    }

    private function vendor(string $stateCode = '33', string $treatment = 'registered'): Contact
    {
        return $this->customer($stateCode, [
            'type' => Contact::VENDOR,
            'display_name' => 'Vendor '.$stateCode,
            'gst_treatment' => $treatment,
            'gstin' => in_array($treatment, ['registered', 'sez'], true) ? $stateCode.'AAACV1234A1Z5' : null,
        ]);
    }

    private function billPayload(Contact $vendor, array $overrides = []): array
    {
        return array_merge([
            'contact_id' => $vendor->id,
            'bill_number' => 'V-101',
            'bill_date' => today()->toDateString(),
            'due_date' => today()->addDays(15)->toDateString(),
            'source_of_supply_id' => $vendor->place_of_supply_id,
            'lines' => [[
                'name' => 'Printer paper',
                'quantity' => 10,
                'rate' => '250',
                'discount_percent' => 0,
                'tax_preference' => 'taxable',
                'tax_rate_id' => $this->rateId(18),
            ]],
        ], $overrides);
    }

    public function test_bill_from_a_same_state_vendor_has_cgst_and_sgst()
    {
        $this->post('/bills', $this->billPayload($this->vendor('33')))->assertSessionHasNoErrors();

        $bill = Bill::with('items')->first();
        $this->assertSame(Bill::OPEN, $bill->status);
        $this->assertFalse($bill->is_inter_state);
        $this->assertSame('2500.00', $bill->subtotal);
        $this->assertSame('225.00', $bill->cgst_total);
        $this->assertSame('225.00', $bill->sgst_total);
        $this->assertSame('2950.00', $bill->total);
        $this->assertSame('2950.00', $bill->balance_due);
        $this->assertSame('Vendor 33', $bill->vendor_name);
        $this->assertCount(1, $bill->items);
    }

    public function test_bill_from_another_state_has_igst()
    {
        $this->post('/bills', $this->billPayload($this->vendor('29')))->assertSessionHasNoErrors();

        $bill = Bill::first();
        $this->assertTrue($bill->is_inter_state);
        $this->assertSame('450.00', $bill->igst_total);
        $this->assertSame('0.00', $bill->cgst_total);
    }

    public function test_unregistered_vendor_bill_carries_no_gst()
    {
        $this->post('/bills', $this->billPayload($this->vendor('33', 'unregistered')))->assertSessionHasNoErrors();

        $bill = Bill::first();
        $this->assertFalse($bill->charges_tax);
        $this->assertSame('2500.00', $bill->total);
    }

    public function test_bill_number_is_unique_per_vendor_only()
    {
        $first = $this->vendor('33');
        $second = $this->vendor('29');

        $this->post('/bills', $this->billPayload($first))->assertSessionHasNoErrors();
        $this->post('/bills', $this->billPayload($first))->assertSessionHasErrors('bill_number');
        $this->post('/bills', $this->billPayload($second, ['source_of_supply_id' => State::where('gst_code', '29')->value('id')]))->assertSessionHasNoErrors();

        $this->assertSame(2, Bill::count());
    }

    public function test_a_customer_cannot_be_billed_as_a_vendor()
    {
        $this->post('/bills', $this->billPayload($this->customer('33')))->assertSessionHasErrors('contact_id');
    }

    public function test_future_bill_date_is_rejected()
    {
        $this->post('/bills', $this->billPayload($this->vendor(), [
            'bill_date' => today()->addDay()->toDateString(),
            'due_date' => today()->addDays(10)->toDateString(),
        ]))->assertSessionHasErrors('bill_date');
    }

    public function test_attachment_is_stored_privately_and_served_to_viewers_only()
    {
        Storage::fake('local');
        $file = UploadedFile::fake()->create('vendor-invoice.pdf', 120, 'application/pdf');

        $this->post('/bills', $this->billPayload($this->vendor(), ['attachment' => $file]))->assertSessionHasNoErrors();
        $bill = Bill::first();

        $this->assertSame('vendor-invoice.pdf', $bill->attachment_name);
        $this->assertStringStartsWith("companies/{$this->admin->current_company_id}/bills/", $bill->attachment_path);
        Storage::disk('local')->assertExists($bill->attachment_path);
        $this->assertArrayNotHasKey('attachment_path', $bill->toArray());

        $this->get(route('bills.attachment', $bill))->assertOk();

        // Another company cannot reach it.
        $outsider = User::factory()->withCompany()->create();
        $this->actingAs($outsider)->get(route('bills.attachment', $bill))->assertNotFound();
    }

    public function test_attachment_type_is_checked()
    {
        $file = UploadedFile::fake()->create('script.exe', 10, 'application/octet-stream');

        $this->post('/bills', $this->billPayload($this->vendor(), ['attachment' => $file]))->assertSessionHasErrors('attachment');
    }

    public function test_update_replaces_lines_and_delete_removes_the_file()
    {
        Storage::fake('local');
        $vendor = $this->vendor();
        $this->post('/bills', $this->billPayload($vendor, ['attachment' => UploadedFile::fake()->image('bill.jpg')]));
        $bill = Bill::first();
        $path = $bill->attachment_path;

        $this->post(route('bills.update', $bill), $this->billPayload($vendor, [
            '_method' => 'put',
            'lines' => [['name' => 'Toner', 'quantity' => 1, 'rate' => '1000', 'tax_preference' => 'taxable', 'tax_rate_id' => $this->rateId(18)]],
        ]))->assertSessionHasNoErrors();

        $bill->refresh();
        $this->assertSame('1180.00', $bill->total);
        $this->assertSame(['Toner'], $bill->items()->pluck('name')->all());
        Storage::disk('local')->assertExists($path); // kept: no new file and not removed

        $this->delete(route('bills.destroy', $bill))->assertRedirect(route('bills.index'));
        $this->assertSame(0, Bill::count());
        Storage::disk('local')->assertMissing($path);
    }

    public function test_staff_cannot_see_bills()
    {
        $staff = $this->memberWithRole('Staff');

        $this->actingAs($staff)->get('/bills')->assertForbidden();
    }

    public function test_other_companies_bills_are_not_found()
    {
        $this->post('/bills', $this->billPayload($this->vendor()));
        $bill = Bill::first();

        $outsider = User::factory()->withCompany()->create();
        $this->actingAs($outsider)->get(route('bills.show', $bill))->assertNotFound();
    }
}
