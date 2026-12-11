<?php

namespace Tests\Feature\Organization;

use App\Models\Item;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaxRatesAndUnitsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->withCompany()->create();
        $this->actingAs($this->admin);
    }

    public function test_admin_can_add_a_rate_and_make_it_the_only_default()
    {
        $this->get('/organization/tax-rates')->assertOk();

        $this->post('/organization/tax-rates', ['name' => 'GST 12%', 'rate' => '12', 'is_default' => true])->assertSessionHasNoErrors();
        $this->assertSame(['GST 12%'], TaxRate::where('is_default', true)->pluck('name')->all());

        // Same percentage or name twice is rejected; rates stay between 0 and 100.
        $this->post('/organization/tax-rates', ['name' => 'Twelve', 'rate' => '12.00'])->assertSessionHasErrors('rate');
        $this->post('/organization/tax-rates', ['name' => 'GST 12%', 'rate' => '13'])->assertSessionHasErrors('name');
        $this->post('/organization/tax-rates', ['name' => 'Too high', 'rate' => '101'])->assertSessionHasErrors('rate');
    }

    public function test_rate_in_use_cannot_be_deleted()
    {
        $rate = TaxRate::where('rate', 5)->first();
        Item::factory()->create(['company_id' => $this->admin->current_company_id, 'tax_preference' => 'taxable', 'tax_rate_id' => $rate->id]);

        $this->delete(route('tax-rates.destroy', $rate))->assertSessionHas('error');
        $this->assertModelExists($rate);

        $unused = TaxRate::where('rate', 40)->first();
        $this->delete(route('tax-rates.destroy', $unused))->assertSessionHas('success');
        $this->assertModelMissing($unused);
    }

    public function test_units_can_be_added_and_unused_ones_deleted()
    {
        $this->get('/organization/units')->assertOk();

        $this->post('/organization/units', ['name' => 'Dozen', 'uqc' => 'DOZ'])->assertSessionHasNoErrors();
        $this->post('/organization/units', ['name' => 'Dozen', 'uqc' => 'DOZ'])->assertSessionHasErrors('name');
        $this->post('/organization/units', ['name' => 'Crate', 'uqc' => 'XYZ'])->assertSessionHasErrors('uqc');

        $kg = Unit::where('name', 'Kg')->first();
        Item::factory()->create(['company_id' => $this->admin->current_company_id, 'unit_id' => $kg->id]);
        $this->delete(route('units.destroy', $kg))->assertSessionHas('error');
        $this->assertModelExists($kg);
    }

    public function test_rates_and_units_of_another_company_are_not_reachable()
    {
        $other = User::factory()->withCompany()->create();
        $rate = TaxRate::withoutGlobalScopes()->where('company_id', $other->current_company_id)->first();
        $unit = Unit::withoutGlobalScopes()->where('company_id', $other->current_company_id)->first();

        $this->actingAs($this->admin);
        $this->delete(route('tax-rates.destroy', $rate->id))->assertNotFound();
        $this->put(route('units.update', $unit->id), ['name' => 'X', 'uqc' => 'NOS'])->assertNotFound();
    }

    public function test_staff_cannot_manage_rates_or_units()
    {
        $staff = User::factory()->create();
        $company = $this->admin->currentCompany;
        $company->users()->attach($staff->id);
        $staff->forceFill(['current_company_id' => $company->id])->save();
        $staff->usePermissionsOf($company);
        $staff->assignRole('Staff');

        $this->actingAs($staff);
        $this->get('/organization/tax-rates')->assertForbidden();
        $this->post('/organization/units', ['name' => 'Dozen', 'uqc' => 'DOZ'])->assertForbidden();
    }
}
