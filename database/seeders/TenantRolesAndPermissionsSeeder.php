<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class TenantRolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $guardName = config('auth.defaults.guard', 'web');

        $permissions = [
            'view_inventory',
            'manage_inventory',
            'view_pos',
            'create_sales',
            'view_reports',
            'manage_users',
            'manage_settings',
        ];

        foreach ($permissions as $permission) {
            \Spatie\Permission\Models\Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => $guardName,
            ]);
        }

        $tenantOwner = \Spatie\Permission\Models\Role::firstOrCreate([
            'name' => 'Tenant Owner',
            'guard_name' => $guardName,
        ]);
        $tenantOwner->syncPermissions($permissions);

        $tenantAdmin = \Spatie\Permission\Models\Role::firstOrCreate([
            'name' => 'Tenant Admin',
            'guard_name' => $guardName,
        ]);
        $tenantAdmin->syncPermissions([
            'view_inventory',
            'manage_inventory',
            'view_pos',
            'create_sales',
            'view_reports',
            'manage_users',
            'manage_settings',
        ]);

        $tenantUser = \Spatie\Permission\Models\Role::firstOrCreate([
            'name' => 'Tenant User',
            'guard_name' => $guardName,
        ]);
        $tenantUser->syncPermissions([
            'view_inventory',
            'view_pos',
            'create_sales',
        ]);
    }
}
