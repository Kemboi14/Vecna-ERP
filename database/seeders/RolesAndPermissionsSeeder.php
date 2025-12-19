<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Reset cached roles and permissions
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $guardName = config('auth.defaults.guard', 'web');

        // Create permissions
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

        // Create roles and assign permissions

        // Super Admin
        $superAdmin = \Spatie\Permission\Models\Role::firstOrCreate([
            'name' => 'Super Admin',
            'guard_name' => $guardName,
        ]);
        // Super Admin gets all permissions (via Gate::before in AuthServiceProvider usually, but let's assign anyway)
        $superAdmin->syncPermissions($permissions);

        // Branch Manager
        $manager = \Spatie\Permission\Models\Role::firstOrCreate([
            'name' => 'Branch Manager',
            'guard_name' => $guardName,
        ]);
        $manager->syncPermissions([
            'view_inventory',
            'manage_inventory',
            'view_pos',
            'create_sales',
            'view_reports',
        ]);

        // Cashier
        $cashier = \Spatie\Permission\Models\Role::firstOrCreate([
            'name' => 'Cashier',
            'guard_name' => $guardName,
        ]);
        $cashier->syncPermissions([
            'view_pos',
            'create_sales',
        ]);

        // Accountant
        $accountant = \Spatie\Permission\Models\Role::firstOrCreate([
            'name' => 'Accountant',
            'guard_name' => $guardName,
        ]);
        $accountant->syncPermissions([
            'view_reports',
            'view_inventory',
        ]);

        // Tenant Owner
        $tenantOwner = \Spatie\Permission\Models\Role::firstOrCreate([
            'name' => 'tenant-owner',
            'guard_name' => $guardName,
        ]);
        $tenantOwner->syncPermissions($permissions);
    }
}
