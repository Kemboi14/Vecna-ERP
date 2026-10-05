<?php

namespace Modules\Core\Filament\Concerns;

use Modules\Core\Support\Plan;

/**
 * Plan + permission gate for custom Filament pages.
 *     protected static function requiredPermission(): string { return 'inventory.manage'; }
 */
trait ChecksPageAccess
{
    abstract protected static function requiredPermission(): string;

    public static function canAccess(): bool
    {
        $permission = static::requiredPermission();
        $module = explode('.', $permission)[0];
        $user = auth()->user();

        $planModule = match ($module) {
            'payroll' => 'hr',
            'users', 'settings' => null,
            default => $module,
        };

        return $user !== null
            && ($planModule === null || Plan::allows($planModule))
            && $user->can($permission);
    }
}
