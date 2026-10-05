<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Central (platform) roles. Tenant roles are managed by Modules\Core\Support\Permissions.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::findOrCreate(User::SUPER_ADMIN, 'web');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
