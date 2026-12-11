<?php

namespace App\Http\Controllers\Organization;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use App\Services\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

/**
 * Members of the current company. Each member has one role in each company they belong to.
 */
class UserController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:users.view', only: ['index']),
            new Middleware('permission:users.manage', except: ['index']),
        ];
    }

    public function index(Request $request): Response
    {
        $company = $request->user()->currentCompany;

        $members = $company->users()->with('roles')->orderBy('name')->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_owner' => (bool) $user->pivot->is_owner,
                'role' => $user->roles->first()?->only(['id', 'name']),
                'joined_at' => $user->pivot->created_at?->toDateString(),
            ]);

        return Inertia::render('organization/users/index', [
            'members' => $members,
            'roles' => $this->assignableRoles($company),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $company = $request->user()->currentCompany;
        $existing = User::where('email', strtolower((string) $request->input('email')))->first();

        $data = $request->validate([
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255'],
            'name' => [Rule::requiredIf(! $existing), 'nullable', 'string', 'max:255'],
            'password' => [Rule::requiredIf(! $existing), 'nullable', 'confirmed', Password::defaults()],
            'role_id' => ['required', 'integer', $this->roleRule($company)],
        ]);

        if ($existing && $existing->belongsToCompany($company)) {
            return back()->withErrors(['email' => 'This user is already a member of this company.']);
        }

        $member = DB::transaction(function () use ($existing, $data, $company) {
            // An existing KhataFlow user keeps their own password; they just gain access to this company.
            $member = $existing ?? User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);

            $company->users()->attach($member->id, ['is_owner' => false]);
            $member->usePermissionsOf($company);
            $member->syncRoles([Role::findById($data['role_id'])]);

            return $member;
        });

        $note = $existing ? ' They can sign in with their existing password.' : '';

        app(AuditLog::class)->custom($company->id, 'user', $member->id, $member->name, 'access given', ['email' => $member->email]);

        return back()->with('success', "{$member->name} added to {$company->name}.{$note}");
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $company = $request->user()->currentCompany;
        $this->ensureManageable($request, $company, $user);

        $data = $request->validate(['role_id' => ['required', 'integer', $this->roleRule($company)]]);

        $user->usePermissionsOf($company);
        $role = Role::findById($data['role_id']);
        $user->syncRoles([$role]);
        app(AuditLog::class)->custom($company->id, 'user', $user->id, $user->name, 'role changed', ['role' => $role->name]);

        return back()->with('success', "{$user->name}'s role updated.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $company = $request->user()->currentCompany;
        $this->ensureManageable($request, $company, $user);

        DB::transaction(function () use ($company, $user) {
            $user->usePermissionsOf($company);
            $user->syncRoles([]);
            $company->users()->detach($user->id);

            if ((int) $user->current_company_id === (int) $company->id) {
                $user->forceFill(['current_company_id' => null])->save();
            }
        });

        app(AuditLog::class)->custom($company->id, 'user', $user->id, $user->name, 'access removed');

        return back()->with('success', "{$user->name} removed from {$company->name}.");
    }

    /** Members of other companies are 404; the owner and yourself cannot be changed here. */
    private function ensureManageable(Request $request, Company $company, User $user): void
    {
        abort_unless($user->belongsToCompany($company), 404);
        abort_if($user->ownsCompany($company), 403, 'The company owner always keeps the Admin role.');
        abort_if($user->is($request->user()), 403, 'You cannot change your own access.');
    }

    private function roleRule(Company $company)
    {
        return Rule::exists('roles', 'id')->where('company_id', $company->id)->where('guard_name', 'web');
    }

    private function assignableRoles(Company $company): array
    {
        return Role::where('company_id', $company->id)
            ->orderByRaw('name = ? desc', [config('khataflow.admin_role')])
            ->orderBy('name')
            ->get(['id', 'name'])
            ->all();
    }
}
