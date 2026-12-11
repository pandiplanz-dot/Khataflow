<?php

namespace Tests\Feature\Organization;

use App\Models\Company;
use App\Models\User;
use App\Services\CompanyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RolesAndUsersTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->withCompany()->create();
        $this->company = $this->admin->currentCompany;
    }

    private function role(string $name, ?Company $company = null): Role
    {
        return Role::where('company_id', ($company ?? $this->company)->id)->where('name', $name)->firstOrFail();
    }

    /** Add a user to the admin's company with the given role. */
    private function member(string $roleName): User
    {
        $this->actingAs($this->admin)->post('/organization/users', [
            'name' => "$roleName User",
            'email' => strtolower($roleName).'@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role_id' => $this->role($roleName)->id,
        ])->assertSessionHasNoErrors();

        return User::where('email', strtolower($roleName).'@example.com')->firstOrFail();
    }

    public function test_admin_can_create_a_role_with_permissions()
    {
        $this->actingAs($this->admin)
            ->post('/organization/roles', ['name' => 'Sales Executive', 'permissions' => ['customers.view', 'invoices.create']])
            ->assertRedirect(route('roles.index'));

        $role = $this->role('Sales Executive');
        $this->assertEqualsCanonicalizing(['customers.view', 'invoices.create'], $role->permissions->pluck('name')->all());
    }

    public function test_role_names_are_unique_per_company_and_admin_is_reserved()
    {
        $this->actingAs($this->admin)->post('/organization/roles', ['name' => 'Staff'])->assertSessionHasErrors('name');
        $this->post('/organization/roles', ['name' => 'Admin'])->assertSessionHasErrors('name');

        // Another company may use the same role name.
        $other = User::factory()->withCompany()->create();
        $this->actingAs($other)->post('/organization/roles', ['name' => 'Sales'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/organization/roles', ['name' => 'Sales'])->assertSessionHasNoErrors();
    }

    public function test_unknown_permissions_are_rejected()
    {
        $this->actingAs($this->admin)
            ->post('/organization/roles', ['name' => 'Hacker', 'permissions' => ['everything.delete']])
            ->assertSessionHasErrors('permissions.0');
    }

    public function test_admin_role_cannot_be_edited_or_deleted()
    {
        $admin = $this->role('Admin');

        $this->actingAs($this->admin)->put(route('roles.update', $admin), ['name' => 'Boss', 'permissions' => []])->assertForbidden();
        $this->delete(route('roles.destroy', $admin))->assertForbidden();
    }

    public function test_role_in_use_cannot_be_deleted_but_unused_role_can()
    {
        $this->member('Staff');

        $this->actingAs($this->admin)->delete(route('roles.destroy', $this->role('Staff')))->assertSessionHas('error');
        $this->assertNotNull(Role::find($this->role('Staff')->id));

        $this->delete(route('roles.destroy', $this->role('Accountant')))->assertSessionHas('success');
        $this->assertFalse(Role::where('company_id', $this->company->id)->where('name', 'Accountant')->exists());
    }

    public function test_roles_of_another_company_are_not_reachable()
    {
        $other = User::factory()->withCompany()->create();
        $foreignRole = $this->role('Staff', $other->currentCompany);

        $this->actingAs($this->admin)->get(route('roles.edit', $foreignRole))->assertNotFound();
        $this->delete(route('roles.destroy', $foreignRole))->assertNotFound();
    }

    public function test_staff_cannot_manage_roles_or_users()
    {
        $staff = $this->member('Staff');

        $this->actingAs($staff)->get('/organization/roles')->assertForbidden();
        $this->get('/organization/users')->assertForbidden();
        $this->get('/organization/company')->assertForbidden();
        $this->post('/organization/roles', ['name' => 'Sneaky'])->assertForbidden();
        $this->get('/dashboard')->assertOk();
    }

    public function test_accountant_can_view_but_not_manage_users()
    {
        $accountant = $this->member('Accountant');

        $this->actingAs($accountant)->get('/organization/users')->assertOk();
        $this->get('/organization/roles')->assertOk();
        $this->post('/organization/users', ['email' => 'x@example.com'])->assertForbidden();
    }

    public function test_permissions_are_scoped_per_company()
    {
        // Staff in the admin's company, but Admin of their own company.
        $staff = $this->member('Staff');
        $ownCompany = app(CompanyService::class)
            ->createForOwner($staff, Company::factory()->raw(['name' => 'Staff Own Co']));

        $this->actingAs($staff)->get('/organization/roles')->assertOk(); // now in their own company

        $this->post(route('company.switch', $this->company));
        $this->get('/organization/roles')->assertForbidden();

        $this->post(route('company.switch', $ownCompany));
        $this->get('/organization/roles')->assertOk();
    }

    public function test_existing_user_can_be_added_to_another_company_by_email()
    {
        $existing = User::factory()->withCompany()->create(['email' => 'shared@example.com']);

        $this->actingAs($this->admin)
            ->post('/organization/users', ['email' => 'shared@example.com', 'role_id' => $this->role('Accountant')->id])
            ->assertSessionHasNoErrors();

        $this->assertTrue($existing->belongsToCompany($this->company));
        $this->assertCount(2, $existing->companies);

        $this->post('/organization/users', ['email' => 'shared@example.com', 'role_id' => $this->role('Staff')->id])
            ->assertSessionHasErrors('email');
    }

    public function test_admin_can_change_a_members_role_and_remove_them()
    {
        $member = $this->member('Staff');

        $this->actingAs($this->admin)
            ->put(route('users.update', $member), ['role_id' => $this->role('Accountant')->id])
            ->assertSessionHasNoErrors();

        setPermissionsTeamId($this->company->id);
        $this->assertSame(['Accountant'], $member->fresh()->getRoleNames()->all());

        $this->delete(route('users.destroy', $member))->assertSessionHas('success');
        $this->assertFalse($member->fresh()->belongsToCompany($this->company));
        $this->assertNull($member->fresh()->current_company_id);
    }

    public function test_owner_and_self_cannot_be_changed_or_removed()
    {
        $this->member('Admin'); // second admin
        $secondAdmin = User::where('email', 'admin@example.com')->first();

        // Second admin cannot demote or remove the owner.
        $this->actingAs($secondAdmin)
            ->put(route('users.update', $this->admin), ['role_id' => $this->role('Staff')->id])
            ->assertForbidden();
        $this->delete(route('users.destroy', $this->admin))->assertForbidden();

        // Nobody can change their own access.
        $this->put(route('users.update', $secondAdmin), ['role_id' => $this->role('Staff')->id])->assertForbidden();
    }

    public function test_members_of_another_company_cannot_be_managed()
    {
        $outsider = User::factory()->withCompany()->create();

        $this->actingAs($this->admin)
            ->put(route('users.update', $outsider), ['role_id' => $this->role('Staff')->id])
            ->assertNotFound();
    }

    public function test_cannot_assign_a_role_from_another_company()
    {
        $other = User::factory()->withCompany()->create();

        $this->actingAs($this->admin)->post('/organization/users', [
            'name' => 'X', 'email' => 'x@example.com', 'password' => 'password', 'password_confirmation' => 'password',
            'role_id' => $this->role('Admin', $other->currentCompany)->id,
        ])->assertSessionHasErrors('role_id');
    }

    public function test_sync_command_gives_admin_roles_new_permissions()
    {
        config()->set('khataflow.permissions.Reports', ['reports.view' => 'View reports', 'reports.export' => 'Export reports']);

        $this->artisan('khataflow:sync-permissions')->assertSuccessful();

        $this->assertTrue($this->role('Admin')->fresh()->hasPermissionTo('reports.export'));
        $this->assertFalse($this->role('Staff')->fresh()->hasPermissionTo('reports.export'));
    }
}
