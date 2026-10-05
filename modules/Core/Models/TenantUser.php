<?php

namespace Modules\Core\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * Central directory entry mapping an e-mail address to a workspace.
 */
class TenantUser extends Model
{
    use CentralConnection;

    protected $table = 'tenant_users';

    protected $fillable = ['tenant_id', 'email', 'role'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public static function record(string $tenantId, string $email, string $role = 'user'): self
    {
        return static::updateOrCreate(
            ['tenant_id' => $tenantId, 'email' => strtolower($email)],
            ['role' => $role],
        );
    }

    public static function forget(string $tenantId, string $email): void
    {
        static::where('tenant_id', $tenantId)->where('email', strtolower($email))->delete();
    }
}
