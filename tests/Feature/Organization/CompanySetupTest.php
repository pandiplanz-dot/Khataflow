<?php

namespace Tests\Feature\Organization;

use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CompanySetupTest extends TestCase
{
    use RefreshDatabase;

    private function validData(array $overrides = []): array
    {
        $tn = State::where('gst_code', '33')->first();

        return array_merge([
            'name' => 'Sri Murugan Traders',
            'gstin' => '33ABCDE1234F1Z5',
            'pan' => 'ABCDE1234F',
            'address_line1' => '12 Gandhi Road',
            'city' => 'Chennai',
            'state_id' => $tn->id,
            'pincode' => '600001',
            'currency' => 'INR',
            'fy_start_month' => 4,
        ], $overrides);
    }

    public function test_user_without_company_is_sent_to_setup()
    {
        $this->actingAs(User::factory()->create());

        $this->get('/dashboard')->assertRedirect(route('company.setup'));
        $this->get('/company/setup')->assertOk();
    }

    public function test_creating_a_company_makes_user_owner_and_admin_with_default_roles()
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/company/setup', $this->validData(['logo' => UploadedFile::fake()->image('logo.png')]))
            ->assertRedirect(route('dashboard'));

        $user->refresh();
        $company = $user->currentCompany;

        $this->assertSame('Sri Murugan Traders', $company->name);
        $this->assertTrue($user->ownsCompany($company));
        Storage::disk('public')->assertExists($company->logo_path);

        $this->assertEqualsCanonicalizing(
            ['Admin', 'Accountant', 'Staff'],
            Role::where('company_id', $company->id)->pluck('name')->all(),
        );

        setPermissionsTeamId($company->id);
        $this->assertTrue($user->hasRole('Admin'));
        $this->assertTrue($user->can('roles.manage'));

        $this->get('/dashboard')->assertOk();
    }

    public function test_gstin_must_match_the_selected_state()
    {
        $karnataka = State::where('gst_code', '29')->first();

        $this->actingAs(User::factory()->create())
            ->post('/company/setup', $this->validData(['state_id' => $karnataka->id]))
            ->assertSessionHasErrors('gstin');
    }

    public function test_pan_must_match_the_pan_inside_the_gstin()
    {
        $this->actingAs(User::factory()->create())
            ->post('/company/setup', $this->validData(['pan' => 'ZZZZZ9999Z']))
            ->assertSessionHasErrors('pan');
    }

    public function test_invalid_gstin_and_pincode_are_rejected()
    {
        $this->actingAs(User::factory()->create())
            ->post('/company/setup', $this->validData(['gstin' => '33ABC', 'pincode' => '012345']))
            ->assertSessionHasErrors(['gstin', 'pincode']);
    }

    public function test_gstin_is_optional_for_unregistered_businesses()
    {
        $this->actingAs(User::factory()->create())
            ->post('/company/setup', $this->validData(['gstin' => '', 'pan' => '']))
            ->assertSessionHasNoErrors();
    }

    public function test_user_can_switch_between_their_companies_only()
    {
        $user = User::factory()->withCompany(['name' => 'First Co'])->create();
        $this->actingAs($user)->post('/company/setup', $this->validData(['name' => 'Second Co']));
        $first = $user->companies()->where('name', 'First Co')->first();

        $this->post(route('company.switch', $first))->assertRedirect(route('dashboard'));
        $this->assertSame($first->id, $user->refresh()->current_company_id);

        $stranger = User::factory()->withCompany()->create();
        $this->post(route('company.switch', $stranger->current_company_id))->assertForbidden();
    }

    public function test_admin_can_update_company_details()
    {
        $user = User::factory()->withCompany()->create();

        $this->actingAs($user)
            ->post('/organization/company', $this->validData(['name' => 'Renamed Traders']))
            ->assertSessionHasNoErrors();

        $this->assertSame('Renamed Traders', $user->refresh()->currentCompany->name);
    }
}
