<?php

namespace Modules\Core\Filament\Concerns;

use Illuminate\Database\Eloquent\Model;
use Modules\Core\Support\Plan;

/**
 * Plan + permission gate for Filament resources.
 *
 * A resource declares its module (and optionally a stricter manage permission):
 *     protected static function module(): string { return 'inventory'; }
 */
trait ChecksModuleAccess
{
    abstract protected static function module(): string;

    protected static function managePermission(): string
    {
        return static::module() . '.manage';
    }

    protected static function userCan(string $permission): bool
    {
        $user = auth()->user();

        return $user !== null && Plan::allows(static::module()) && $user->can($permission);
    }

    public static function canViewAny(): bool
    {
        return static::userCan(static::module() . '.view');
    }

    public static function canView(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canCreate(): bool
    {
        return static::userCan(static::managePermission());
    }

    public static function canEdit(Model $record): bool
    {
        return static::userCan(static::managePermission());
    }

    public static function canDelete(Model $record): bool
    {
        return static::userCan(static::managePermission());
    }

    public static function canDeleteAny(): bool
    {
        return static::userCan(static::managePermission());
    }
}
