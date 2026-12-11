<?php

namespace Tests\Feature\Items;

use App\Models\Item;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ItemsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->withCompany()->create();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'type' => 'goods',
            'name' => 'Dell Latitude 5440',
            'sku' => 'LAP-5440',
            'unit_id' => Unit::where('name', 'Nos')->value('id'),
            'hsn_sac' => '8471 30',
            'tax_preference' => 'taxable',
            'tax_rate_id' => TaxRate::where('rate', 18)->value('id'),
            'is_sellable' => true,
            'selling_price' => '65000.50',
            'sales_description' => '14" business laptop',
            'is_purchasable' => true,
            'purchase_price' => '58000',
        ], $overrides);
    }

    private function memberWithRole(string $role): User
    {
        $user = User::factory()->create();
        $company = $this->admin->currentCompany;
        $company->users()->attach($user->id);
        $user->forceFill(['current_company_id' => $company->id])->save();
        $user->usePermissionsOf($company);
        $user->assignRole(Role::where('company_id', $company->id)->where('name', $role)->first());

        return $user;
    }

    public function test_new_company_gets_default_tax_rates_and_units()
    {
        $this->actingAs($this->admin);

        $this->assertSame(['0.25', '3.00', '5.00', '18.00', '40.00'], TaxRate::orderBy('rate')->pluck('rate')->all());
        $this->assertSame(['GST 18%'], TaxRate::where('is_default', true)->pluck('name')->all());
        $this->assertSame('NOS', Unit::where('name', 'Nos')->value('uqc'));
    }

    public function test_admin_can_create_a_taxable_goods_item()
    {
        $this->actingAs($this->admin)->get('/items/create')->assertOk();
        $this->post('/items', $this->payload())->assertRedirect(route('items.index'));

        $item = Item::with('taxRate')->firstOrFail();
        $this->assertSame($this->admin->current_company_id, $item->company_id);
        $this->assertSame('847130', $item->hsn_sac); // spaces removed
        $this->assertSame('65000.50', $item->selling_price);
        $this->assertSame('58000.00', $item->purchase_price);
        $this->assertSame('18.00', $item->taxRate->rate);

        $this->get('/items')->assertOk()->assertInertia(fn ($page) => $page
            ->component('items/index')
            ->where('items.data.0.name', 'Dell Latitude 5440')
            ->where('items.data.0.tax_rate', 'GST 18%'));
    }

    public function test_service_needs_a_sac_code_and_goods_an_hsn_code()
    {
        $this->actingAs($this->admin);

        $this->post('/items', $this->payload(['type' => 'service', 'name' => 'Consulting', 'hsn_sac' => '8471']))
            ->assertSessionHasErrors('hsn_sac');
        $this->post('/items', $this->payload(['type' => 'goods', 'hsn_sac' => '84713']))
            ->assertSessionHasErrors('hsn_sac');
        $this->post('/items', $this->payload(['type' => 'service', 'name' => 'Consulting', 'sku' => null, 'hsn_sac' => '998314']))
            ->assertSessionHasNoErrors();
    }

    public function test_taxable_item_needs_a_rate_and_other_preferences_drop_it()
    {
        $this->actingAs($this->admin);

        $this->post('/items', $this->payload(['tax_rate_id' => null]))->assertSessionHasErrors('tax_rate_id');

        $this->post('/items', $this->payload(['tax_preference' => 'exempt']))->assertSessionHasNoErrors();
        $this->assertNull(Item::firstOrFail()->tax_rate_id);
    }

    public function test_prices_follow_the_sell_and_buy_toggles()
    {
        $this->actingAs($this->admin);

        $this->post('/items', $this->payload(['selling_price' => '']))->assertSessionHasErrors('selling_price');
        $this->post('/items', $this->payload(['is_sellable' => false, 'is_purchasable' => false]))->assertSessionHasErrors('is_sellable');
        $this->post('/items', $this->payload(['selling_price' => '10.555']))->assertSessionHasErrors('selling_price');

        // Not bought: the cost price is cleared even if sent.
        $this->post('/items', $this->payload(['is_purchasable' => false]))->assertSessionHasNoErrors();
        $this->assertNull(Item::firstOrFail()->purchase_price);
    }

    public function test_name_and_sku_are_unique_per_company_only()
    {
        $this->actingAs($this->admin)->post('/items', $this->payload())->assertSessionHasNoErrors();
        $this->post('/items', $this->payload(['sku' => 'OTHER']))->assertSessionHasErrors('name');
        $this->post('/items', $this->payload(['name' => 'Other laptop']))->assertSessionHasErrors('sku');

        // A deleted item frees its name.
        Item::firstOrFail()->delete();
        $this->post('/items', $this->payload())->assertSessionHasNoErrors();

        // Another company can use the same name, with its own rate and unit.
        $other = User::factory()->withCompany()->create();
        $this->actingAs($other);
        $this->post('/items', $this->payload([
            'unit_id' => Unit::where('name', 'Nos')->value('id'),
            'tax_rate_id' => TaxRate::where('rate', 18)->value('id'),
        ]))->assertSessionHasNoErrors();
    }

    public function test_cannot_use_another_companys_tax_rate_or_unit()
    {
        $other = User::factory()->withCompany()->create();
        $foreignRate = TaxRate::withoutGlobalScopes()->where('company_id', $other->current_company_id)->value('id');
        $foreignUnit = Unit::withoutGlobalScopes()->where('company_id', $other->current_company_id)->value('id');

        $this->actingAs($this->admin)
            ->post('/items', $this->payload(['tax_rate_id' => $foreignRate, 'unit_id' => $foreignUnit]))
            ->assertSessionHasErrors(['tax_rate_id', 'unit_id']);
    }

    public function test_items_of_another_company_are_not_reachable()
    {
        $other = User::factory()->withCompany()->create();
        $foreign = Item::factory()->create(['company_id' => $other->current_company_id]);

        $this->actingAs($this->admin);
        $this->get(route('items.edit', $foreign->id))->assertNotFound();
        $this->put(route('items.update', $foreign->id), $this->payload())->assertNotFound();
        $this->delete(route('items.destroy', $foreign->id))->assertNotFound();
        $this->get('/items')->assertInertia(fn ($page) => $page->where('items.total', 0));
    }

    public function test_admin_can_update_toggle_and_delete_an_item()
    {
        $item = Item::factory()->create(['company_id' => $this->admin->current_company_id]);
        $this->actingAs($this->admin);

        $this->put(route('items.update', $item), $this->payload(['name' => 'Renamed']))->assertRedirect(route('items.index'));
        $this->assertSame('Renamed', $item->fresh()->name);

        $this->patch(route('items.status', $item))->assertSessionHas('success');
        $this->assertFalse($item->fresh()->is_active);
        $this->get('/items')->assertInertia(fn ($page) => $page->where('items.total', 0));
        $this->get('/items?status=inactive')->assertInertia(fn ($page) => $page->where('items.total', 1));

        $this->delete(route('items.destroy', $item))->assertSessionHas('success');
        $this->assertSoftDeleted($item);
    }

    public function test_search_and_type_filter()
    {
        $companyId = $this->admin->current_company_id;
        Item::factory()->create(['company_id' => $companyId, 'name' => 'Steel rod', 'sku' => 'ST-1']);
        Item::factory()->create(['company_id' => $companyId, 'name' => 'Installation', 'type' => 'service', 'hsn_sac' => '995461']);

        $this->actingAs($this->admin);
        $this->get('/items?search=st-1')->assertInertia(fn ($page) => $page->where('items.total', 1)->where('items.data.0.name', 'Steel rod'));
        $this->get('/items?search=9954')->assertInertia(fn ($page) => $page->where('items.data.0.name', 'Installation'));
        $this->get('/items?type=service')->assertInertia(fn ($page) => $page->where('items.total', 1));
    }

    public function test_staff_can_view_but_not_change_items()
    {
        $staff = $this->memberWithRole('Staff');
        $item = Item::factory()->create(['company_id' => $this->admin->current_company_id]);

        $this->actingAs($staff);
        $this->get('/items')->assertOk();
        $this->get('/items/create')->assertForbidden();
        $this->post('/items', $this->payload())->assertForbidden();
        $this->put(route('items.update', $item), $this->payload())->assertForbidden();
        $this->delete(route('items.destroy', $item))->assertForbidden();
    }
}
