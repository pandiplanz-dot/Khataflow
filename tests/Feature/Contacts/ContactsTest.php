<?php

namespace Tests\Feature\Contacts;

use App\Models\Contact;
use App\Models\PaymentTerm;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ContactsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        // The admin's company is in Tamil Nadu (33), from CompanyFactory.
        $this->admin = User::factory()->withCompany()->create();
    }

    private function state(string $code): State
    {
        return State::where('gst_code', $code)->firstOrFail();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'contact_type' => 'business',
            'display_name' => 'Bangalore Supplies',
            'company_name' => 'Bangalore Supplies Pvt Ltd',
            'email' => 'accounts@blrsupplies.in',
            'gst_treatment' => 'registered',
            'gstin' => '29ABCDE1234F1Z5',
            'pan' => 'ABCDE1234F',
            'place_of_supply_id' => $this->state('29')->id,
            'billing_address_line1' => '4 MG Road',
            'billing_city' => 'Bengaluru',
            'billing_state_id' => $this->state('29')->id,
            'billing_pincode' => '560001',
            'billing_country' => 'India',
            'shipping_same_as_billing' => true,
            'opening_balance' => '1500.50',
        ], $overrides);
    }

    /** A member of the admin's company with the given role. */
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

    public function test_admin_can_create_a_registered_customer()
    {
        $this->actingAs($this->admin)
            ->post('/customers', $this->payload())
            ->assertRedirect(route('customers.index'));

        $contact = Contact::firstOrFail();
        $this->assertSame(Contact::CUSTOMER, $contact->type);
        $this->assertSame($this->admin->current_company_id, $contact->company_id);
        $this->assertSame('1500.50', $contact->opening_balance);
        // "Same as billing" copied the address.
        $this->assertSame('4 MG Road', $contact->shipping_address_line1);
        $this->assertSame('560001', $contact->shipping_pincode);
        // Karnataka customer, Tamil Nadu company: inter-state.
        $this->assertTrue($contact->isInterState($this->admin->currentCompany));
    }

    public function test_default_payment_term_and_list_page()
    {
        $this->actingAs($this->admin)->get('/customers/create')->assertOk()
            ->assertInertia(fn ($page) => $page->component('contacts/form')->where('defaultPaymentTermId', fn ($id) => $id !== null));

        Contact::factory()->count(3)->create(['company_id' => $this->admin->current_company_id]);

        $this->get('/customers')->assertOk()
            ->assertInertia(fn ($page) => $page->component('contacts/index')->where('contacts.total', 3));
    }

    public function test_gstin_is_required_for_registered_and_must_match_place_of_supply()
    {
        $this->actingAs($this->admin)
            ->post('/customers', $this->payload(['gstin' => '']))
            ->assertSessionHasErrors('gstin');

        $this->post('/customers', $this->payload(['place_of_supply_id' => $this->state('33')->id]))
            ->assertSessionHasErrors('gstin');

        $this->post('/customers', $this->payload(['pan' => 'ZZZZZ9999Z']))
            ->assertSessionHasErrors('pan');
    }

    public function test_consumer_needs_no_gstin_and_any_gstin_sent_is_dropped()
    {
        $this->actingAs($this->admin)
            ->post('/customers', $this->payload(['gst_treatment' => 'consumer', 'pan' => '']))
            ->assertSessionHasNoErrors();

        $this->assertNull(Contact::firstOrFail()->gstin);
    }

    public function test_overseas_contact_needs_no_place_of_supply_or_indian_pincode()
    {
        $this->actingAs($this->admin)->post('/customers', $this->payload([
            'gst_treatment' => 'overseas',
            'gstin' => '',
            'pan' => '',
            'place_of_supply_id' => '',
            'billing_country' => 'Singapore',
            'billing_state_id' => '',
            'billing_pincode' => '018956',
        ]))->assertSessionHasNoErrors();

        $contact = Contact::firstOrFail();
        $this->assertNull($contact->place_of_supply_id);
        $this->assertTrue($contact->isInterState($this->admin->currentCompany));
    }

    public function test_indian_pincode_is_validated()
    {
        $this->actingAs($this->admin)
            ->post('/customers', $this->payload(['billing_pincode' => '12345']))
            ->assertSessionHasErrors('billing_pincode');
    }

    public function test_gstin_is_unique_per_type_but_a_customer_can_also_be_a_vendor()
    {
        $this->actingAs($this->admin)->post('/customers', $this->payload())->assertSessionHasNoErrors();
        $this->post('/customers', $this->payload(['display_name' => 'Duplicate']))->assertSessionHasErrors('gstin');
        $this->post('/vendors', $this->payload())->assertSessionHasNoErrors();

        $this->assertSame(1, Contact::where('type', 'vendor')->count());
    }

    public function test_contacts_of_another_company_are_invisible()
    {
        $other = User::factory()->withCompany()->create();
        $foreign = Contact::factory()->create(['company_id' => $other->current_company_id, 'display_name' => 'Secret Co']);

        $this->actingAs($this->admin)->get('/customers')
            ->assertInertia(fn ($page) => $page->where('contacts.total', 0));

        $this->get(route('customers.edit', $foreign))->assertNotFound();
        $this->put(route('customers.update', $foreign), $this->payload())->assertNotFound();
        $this->delete(route('customers.destroy', $foreign))->assertNotFound();
        $this->assertNotSoftDeleted($foreign);
    }

    public function test_a_customer_is_not_reachable_through_vendor_urls()
    {
        $customer = Contact::factory()->create(['company_id' => $this->admin->current_company_id]);

        $this->actingAs($this->admin)->get(route('vendors.edit', $customer))->assertNotFound();
        $this->delete(route('vendors.destroy', $customer))->assertNotFound();
    }

    public function test_search_and_status_filters()
    {
        $companyId = $this->admin->current_company_id;
        Contact::factory()->create(['company_id' => $companyId, 'display_name' => 'Anand Textiles']);
        Contact::factory()->create(['company_id' => $companyId, 'display_name' => 'Bala Stores', 'is_active' => false]);
        Contact::factory()->create(['company_id' => $companyId, 'display_name' => 'Chennai Mart', 'gstin' => '33AAAAA1111A1Z1']);

        $this->actingAs($this->admin);
        $this->get('/customers?search=anand')->assertInertia(fn ($p) => $p->where('contacts.total', 1));
        $this->get('/customers?search=33AAAAA')->assertInertia(fn ($p) => $p->where('contacts.data.0.display_name', 'Chennai Mart'));
        $this->get('/customers')->assertInertia(fn ($p) => $p->where('contacts.total', 2)); // active only
        $this->get('/customers?status=inactive')->assertInertia(fn ($p) => $p->where('contacts.total', 1));
        $this->get('/customers?status=all')->assertInertia(fn ($p) => $p->where('contacts.total', 3));
    }

    public function test_update_toggle_status_and_soft_delete()
    {
        $contact = Contact::factory()->create(['company_id' => $this->admin->current_company_id]);

        $this->actingAs($this->admin)
            ->put(route('customers.update', $contact), $this->payload(['display_name' => 'Renamed']))
            ->assertSessionHasNoErrors();
        $this->assertSame('Renamed', $contact->fresh()->display_name);

        $this->patch(route('customers.status', $contact));
        $this->assertFalse($contact->fresh()->is_active);

        $this->delete(route('customers.destroy', $contact))->assertSessionHas('success');
        $this->assertSoftDeleted($contact);
    }

    public function test_staff_permissions_on_customers_and_vendors()
    {
        $staff = $this->memberWithRole('Staff'); // customers.view + create only, no vendors
        $contact = Contact::factory()->create(['company_id' => $this->admin->current_company_id]);

        $this->actingAs($staff);
        $this->get('/customers')->assertOk();
        $this->post('/customers', $this->payload())->assertSessionHasNoErrors();
        $this->get(route('customers.edit', $contact))->assertForbidden();
        $this->delete(route('customers.destroy', $contact))->assertForbidden();
        $this->get('/vendors')->assertForbidden();
    }

    public function test_payment_term_from_another_company_is_rejected()
    {
        $other = User::factory()->withCompany()->create();
        $foreignTerm = PaymentTerm::withoutGlobalScopes()->where('company_id', $other->current_company_id)->first();

        $this->actingAs($this->admin)
            ->post('/customers', $this->payload(['payment_term_id' => $foreignTerm->id]))
            ->assertSessionHasErrors('payment_term_id');
    }
}
