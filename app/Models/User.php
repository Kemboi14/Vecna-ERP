<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Modules\Inventory\Models\Location;
use Spatie\Permission\Traits\HasRoles;

/**
 * One model, two databases:
 *  - central database: Vecna platform staff ("Super Admin"), who use the /admin panel;
 *  - tenant database: workspace staff, who use the /app panel of their workspace.
 * The active database is chosen by stancl/tenancy before authentication runs.
 */
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, HasRoles;

    public const SUPER_ADMIN = 'Super Admin';

    protected $fillable = [
        'name',
        'email',
        'password',
        'branch_id',
        'phone',
        'is_active',
        'email_verified_at',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if ($this->is_active === false) {
            return false;
        }

        return match ($panel->getId()) {
            'admin' => ! tenancy()->initialized && $this->hasRole(self::SUPER_ADMIN),
            'app' => tenancy()->initialized,
            default => false,
        };
    }

    /** Branch (top-level location) this user works in. Null = all branches. */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'branch_id');
    }

    public function isOwner(): bool
    {
        return $this->hasRole(\Modules\Core\Support\Permissions::ROLE_OWNER);
    }

    /** Users without a branch, and owners/administrators, see every branch. */
    public function seesAllBranches(): bool
    {
        return $this->branch_id === null
            || $this->hasAnyRole([\Modules\Core\Support\Permissions::ROLE_OWNER, \Modules\Core\Support\Permissions::ROLE_ADMIN]);
    }
}
