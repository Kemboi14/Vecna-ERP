<?php

namespace Modules\Core\Models;

use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;

class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase, HasDomains, \Illuminate\Database\Eloquent\Factories\HasFactory;

    protected $casts = [
        'is_active' => 'boolean',
        'trial_ends_at' => 'datetime',
        'current_period_ends_at' => 'datetime',
        'grace_ends_at' => 'datetime',
        'suspended_at' => 'datetime',
        'data' => 'array',
    ];

    public static function getCustomColumns(): array
    {
        return [
            'id',
            'name',
            'plan_id',
            'is_active',
            'subscription_status',
            'trial_ends_at',
            'current_period_ends_at',
            'grace_ends_at',
            'suspended_at',
            'billing_provider',
            'billing_provider_customer_id',
            'billing_provider_subscription_id',
            'data',
        ];
    }

    public function isWritable(): bool
    {
        if (!$this->is_active) {
            return false;
        }

        $status = $this->subscription_status ?? 'active';

        if (in_array($status, ['suspended', 'canceled'], true)) {
            return false;
        }

        if ($status === 'past_due') {
            if ($this->grace_ends_at) {
                return now()->lessThanOrEqualTo($this->grace_ends_at);
            }

            return false;
        }

        return true;
    }

    public function plan()
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }
}
