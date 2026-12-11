<?php

namespace Tests\Feature\Organization;

use App\Models\Contact;
use App\Models\PaymentTerm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentTermsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->withCompany()->create();
        $this->actingAs($this->admin);
    }

    public function test_new_company_gets_default_terms_with_one_default()
    {
        $this->get('/organization/payment-terms')->assertOk();

        $this->assertSame(5, PaymentTerm::count());
        $this->assertSame(['Net 30'], PaymentTerm::where('is_default', true)->pluck('name')->all());
    }

    public function test_admin_can_add_a_term_and_make_it_the_only_default()
    {
        $this->post('/organization/payment-terms', ['name' => 'Net 7', 'days' => 7, 'is_default' => true])->assertSessionHasNoErrors();

        $this->assertSame(['Net 7'], PaymentTerm::where('is_default', true)->pluck('name')->all());
        $this->post('/organization/payment-terms', ['name' => 'Net 7', 'days' => 9])->assertSessionHasErrors('name');
    }

    public function test_term_in_use_cannot_be_deleted()
    {
        $term = PaymentTerm::where('name', 'Net 15')->first();
        Contact::factory()->create(['company_id' => $this->admin->current_company_id, 'payment_term_id' => $term->id]);

        $this->delete(route('payment-terms.destroy', $term))->assertSessionHas('error');
        $this->assertModelExists($term);

        $unused = PaymentTerm::where('name', 'Net 60')->first();
        $this->delete(route('payment-terms.destroy', $unused))->assertSessionHas('success');
        $this->assertModelMissing($unused);
    }

    public function test_terms_of_another_company_are_not_reachable()
    {
        $other = User::factory()->withCompany()->create();
        $foreign = PaymentTerm::withoutGlobalScopes()->where('company_id', $other->current_company_id)->first();

        $this->actingAs($this->admin)->delete(route('payment-terms.destroy', $foreign->id))->assertNotFound();
        $this->put(route('payment-terms.update', $foreign->id), ['name' => 'X', 'days' => 1])->assertNotFound();
    }
}
