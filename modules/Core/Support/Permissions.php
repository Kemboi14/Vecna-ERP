<?php

namespace Modules\Core\Support;

use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Single source of truth for tenant permissions and default roles.
 */
final class Permissions
{
    public const ROLE_OWNER = 'Owner';
    public const ROLE_ADMIN = 'Administrator';

    /** @return array<string, string> name => label */
    public static function all(): array
    {
        $permissions = [];

        foreach (config('vecna.modules') as $key => $label) {
            $permissions["{$key}.view"] = "View {$label}";
            $permissions["{$key}.manage"] = "Manage {$label}";
        }

        return $permissions + config('vecna.extra_permissions', []);
    }

    /** @return array<string, list<string>> role => permissions ('*' = all) */
    public static function defaultRoles(): array
    {
        return [
            self::ROLE_OWNER => ['*'],
            self::ROLE_ADMIN => ['*'],
            'Accountant' => [
                'finance.view', 'finance.manage', 'finance.post', 'finance.approve',
                'sales.view', 'sales.manage', 'purchasing.view', 'purchasing.manage',
                'crm.view', 'inventory.view', 'reports.view', 'hr.view',
            ],
            'Branch Manager' => [
                'inventory.view', 'inventory.manage', 'pos.view', 'pos.manage', 'pos.void',
                'sales.view', 'sales.manage', 'purchasing.view', 'purchasing.manage',
                'crm.view', 'crm.manage', 'reports.view', 'finance.approve',
            ],
            'Cashier' => ['pos.view', 'pos.manage', 'crm.view', 'inventory.view'],
            'Storekeeper' => ['inventory.view', 'inventory.manage', 'purchasing.view'],
            'Sales Officer' => ['sales.view', 'sales.manage', 'crm.view', 'crm.manage', 'inventory.view'],
            'HR Officer' => ['hr.view', 'hr.manage', 'payroll.process', 'reports.view'],
            'Viewer' => array_values(array_filter(array_keys(self::all()), fn ($p) => str_ends_with($p, '.view'))),
        ];
    }

    /**
     * Create/refresh all permissions and default roles. Idempotent; safe to re-run on upgrade.
     */
    public static function sync(string $guard = 'web'): void
    {
        if (! Schema::hasTable(config('permission.table_names.permissions', 'permissions'))) {
            return;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $all = array_keys(self::all());

        foreach ($all as $name) {
            Permission::findOrCreate($name, $guard);
        }

        foreach (self::defaultRoles() as $roleName => $permissions) {
            $role = Role::findOrCreate($roleName, $guard);
            $role->syncPermissions($permissions === ['*'] ? $all : $permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
