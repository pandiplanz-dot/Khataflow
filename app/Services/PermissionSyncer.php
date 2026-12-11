<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Keeps the permissions table in step with config/khataflow.php and makes
 * sure every company's Admin role holds every permission.
 */
class PermissionSyncer
{
    /** @return list<string> */
    public static function names(): array
    {
        return collect(config('khataflow.permissions'))->flatMap(fn ($group) => array_keys($group))->values()->all();
    }

    /** @return array{created: int, removed: int} */
    public function sync(): array
    {
        $names = self::names();
        $created = 0;
        $removed = 0;

        DB::transaction(function () use ($names, &$created, &$removed) {
            foreach ($names as $name) {
                $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
                $created += $permission->wasRecentlyCreated ? 1 : 0;
            }

            $removed = Permission::whereNotIn('name', $names)->delete();

            app(PermissionRegistrar::class)->forgetCachedPermissions();

            $all = Permission::all();
            Role::where('name', config('khataflow.admin_role'))->get()
                ->each(fn (Role $role) => $role->syncPermissions($all));
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return ['created' => $created, 'removed' => $removed];
    }
}
