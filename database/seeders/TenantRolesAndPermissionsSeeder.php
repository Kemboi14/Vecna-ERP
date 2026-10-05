<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Support\Permissions;

/**
 * Re-syncs tenant permissions and default roles (run inside a tenant context).
 */
class TenantRolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        Permissions::sync();
    }
}
