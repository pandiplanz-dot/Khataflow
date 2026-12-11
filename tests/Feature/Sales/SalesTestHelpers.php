<?php

namespace Tests\Feature\Sales;

use App\Models\Contact;
use App\Models\Item;
use App\Models\State;
use App\Models\TaxRate;
use App\Models\User;
use Spatie\Permission\Models\Role;

/**
 * Shared setup for invoice and payment tests. The admin's company is in Tamil Nadu (33) with a GSTIN.
 */
trait SalesTestHelpers
{
    protected User $admin;

    protected function setUpCompany(): void
    {
        $this->admin = User::factory()->withCompany()->create();
        $this->admin->currentCompany->update(['gstin' => '33ABCDE1234F1Z5']);
        $this->actingAs($this->admin);
    }

    protected function customer(string $stateCode = '33', array $attributes = []): Contact
    {
        return Contact::factory()->create(array_merge([
            'company_id' => $this->admin->current_company_id,
            'display_name' => 'Customer '.$stateCode,
            'email' => 'billing@customer.test',
            'place_of_supply_id' => State::where('gst_code', $stateCode)->value('id'),
            'billing_address_line1' => '1 Main Road',
            'billing_city' => 'City',
            'billing_pincode' => '600001',
        ], $attributes));
    }

    protected function rateId(float $percent): int
    {
        return TaxRate::where('rate', $percent)->value('id');
    }

    protected function invoicePayload(Contact $customer, array $overrides = []): array
    {
        $item = Item::factory()->create([
            'company_id' => $this->admin->current_company_id,
            'tax_preference' => 'taxable',
            'tax_rate_id' => $this->rateId(18),
        ]);

        return array_merge([
            'contact_id' => $customer->id,
            'auto_number' => true,
            'invoice_number' => '',
            'invoice_date' => today()->toDateString(),
            'due_date' => today()->addDays(30)->toDateString(),
            'place_of_supply_id' => $customer->place_of_supply_id,
            'lines' => [[
                'item_id' => $item->id,
                'name' => 'Laptop',
                'hsn_sac' => '8471',
                'quantity' => 2,
                'rate' => '1000',
                'discount_percent' => 0,
                'tax_preference' => 'taxable',
                'tax_rate_id' => $this->rateId(18),
            ]],
        ], $overrides);
    }

    protected function memberWithRole(string $role): User
    {
        $user = User::factory()->create();
        $company = $this->admin->currentCompany;
        $company->users()->attach($user->id);
        $user->forceFill(['current_company_id' => $company->id])->save();
        $user->usePermissionsOf($company);
        $user->assignRole(Role::where('company_id', $company->id)->where('name', $role)->first());

        return $user;
    }
}
