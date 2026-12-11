<?php

namespace App\Http\Controllers\Organization;

use App\Http\Controllers\Controller;
use App\Services\PermissionSyncer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class RoleController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:roles.view', only: ['index']),
            new Middleware('permission:roles.manage', except: ['index']),
        ];
    }

    public function index(Request $request): Response
    {
        $companyId = $request->user()->current_company_id;

        $userCounts = DB::table(config('permission.table_names.model_has_roles'))
            ->where('company_id', $companyId)
            ->selectRaw('role_id, count(*) as total')
            ->groupBy('role_id')
            ->pluck('total', 'role_id');

        $roles = Role::where('company_id', $companyId)
            ->withCount('permissions')
            ->orderByRaw('name = ? desc', [config('khataflow.admin_role')])
            ->orderBy('name')
            ->get()
            ->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'permissions_count' => $role->permissions_count,
                'users_count' => (int) ($userCounts[$role->id] ?? 0),
                'is_locked' => $this->isLocked($role),
            ]);

        return Inertia::render('organization/roles/index', [
            'roles' => $roles,
            'totalPermissions' => count(PermissionSyncer::names()),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('organization/roles/form', [
            'role' => null,
            'permissionGroups' => $this->permissionGroups(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $role = Role::create(['name' => $data['name'], 'guard_name' => 'web', 'company_id' => $request->user()->current_company_id]);
        $role->syncPermissions($data['permissions']);

        return to_route('roles.index')->with('success', "Role \"{$role->name}\" created.");
    }

    public function edit(Request $request, Role $role): Response
    {
        $this->ensureEditable($request, $role);

        return Inertia::render('organization/roles/form', [
            'role' => ['id' => $role->id, 'name' => $role->name, 'permissions' => $role->permissions->pluck('name')],
            'permissionGroups' => $this->permissionGroups(),
        ]);
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        $this->ensureEditable($request, $role);
        $data = $this->validated($request, $role);

        $role->update(['name' => $data['name']]);
        $role->syncPermissions($data['permissions']);

        return to_route('roles.index')->with('success', "Role \"{$role->name}\" updated.");
    }

    public function destroy(Request $request, Role $role): RedirectResponse
    {
        $this->ensureEditable($request, $role);

        $inUse = DB::table(config('permission.table_names.model_has_roles'))
            ->where('role_id', $role->id)->where('company_id', $role->company_id)->exists();

        if ($inUse) {
            return back()->with('error', "\"{$role->name}\" is assigned to users. Give them another role first.");
        }

        $role->delete();

        return back()->with('success', "Role \"{$role->name}\" deleted.");
    }

    private function validated(Request $request, ?Role $role = null): array
    {
        $companyId = $request->user()->current_company_id;

        return $request->validate([
            'name' => [
                'required', 'string', 'max:50',
                Rule::notIn([config('khataflow.admin_role')]),
                Rule::unique('roles', 'name')->where('company_id', $companyId)->where('guard_name', 'web')->ignore($role?->id),
            ],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::in(PermissionSyncer::names())],
        ], [
            'name.not_in' => 'The name ":input" is reserved.',
            'name.unique' => 'A role with this name already exists.',
        ]) + ['permissions' => []];
    }

    /** Roles of other companies are 404; the Admin role cannot be changed. */
    private function ensureEditable(Request $request, Role $role): void
    {
        abort_unless((int) $role->company_id === (int) $request->user()->current_company_id, 404);
        abort_if($this->isLocked($role), 403, 'The Admin role always has every permission and cannot be changed.');
    }

    private function isLocked(Role $role): bool
    {
        return $role->name === config('khataflow.admin_role');
    }

    private function permissionGroups(): array
    {
        return collect(config('khataflow.permissions'))
            ->map(fn ($permissions, $group) => [
                'group' => $group,
                'permissions' => collect($permissions)->map(fn ($label, $name) => compact('name', 'label'))->values(),
            ])
            ->values()
            ->all();
    }
}
