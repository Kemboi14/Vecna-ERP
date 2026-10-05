<?php

namespace Modules\Core\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;

/**
 * A customer organisation using Vecna. Lives in the central database.
 *
 * @property string $id
 * @property string $name
 * @property string|null $subscription_status
 */
class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase, HasDomains;

    /** Tenant ids are readable slugs ("acme"), chosen at sign-up. */
    public $incrementing = false;

    protected $keyType = 'string';

    public function getIncrementing()
    {
        return false;
    }

    public function getKeyType()
    {
        return 'string';
    }

    public const STATUS_TRIALING = 'trialing';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_PAST_DUE = 'past_due';
    public const STATUS_SUSPENDED = 'suspended';
    public const STATUS_CANCELED = 'canceled';

    public const STATUSES = [
        self::STATUS_TRIALING => 'Trialing',
        self::STATUS_ACTIVE => 'Active',
        self::STATUS_PAST_DUE => 'Past due',
        self::STATUS_SUSPENDED => 'Suspended',
        self::STATUS_CANCELED => 'Canceled',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'trial_ends_at' => 'datetime',
        'current_period_ends_at' => 'datetime',
        'grace_ends_at' => 'datetime',
        'suspended_at' => 'datetime',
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
            'created_at',
            'updated_at',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }

    public function directoryUsers(): HasMany
    {
        return $this->hasMany(TenantUser::class, 'tenant_id');
    }

    public function subscriptionPayments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class, 'tenant_id');
    }

    public function primaryDomain(): ?string
    {
        return $this->domains->first()?->domain;
    }

    public function url(string $path = '/'): string
    {
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'http';
        $port = parse_url((string) config('app.url'), PHP_URL_PORT);
        $host = $this->primaryDomain() ?? $this->id . '.' . config('tenancy.tenant_domain_suffix');

        return $scheme . '://' . $host . ($port ? ':' . $port : '') . '/' . ltrim($path, '/');
    }

    /**
     * Whether the workspace accepts changes. Non-paying workspaces become read-only
     * (soft lock) rather than being deleted, so customers never lose their records.
     */
    public function isWritable(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        return match ($this->subscription_status ?? self::STATUS_ACTIVE) {
            self::STATUS_ACTIVE => true,
            self::STATUS_TRIALING => $this->trial_ends_at === null || now()->lessThanOrEqualTo($this->trial_ends_at),
            self::STATUS_PAST_DUE => $this->grace_ends_at !== null && now()->lessThanOrEqualTo($this->grace_ends_at),
            default => false,
        };
    }

    public function readOnlyReason(): ?string
    {
        if ($this->isWritable()) {
            return null;
        }

        if (! $this->is_active) {
            return 'This workspace has been deactivated. Contact Vecna support.';
        }

        return match ($this->subscription_status) {
            self::STATUS_TRIALING => 'Your free trial has ended. Choose a plan to continue making changes.',
            self::STATUS_PAST_DUE => 'Your subscription payment is overdue and the grace period has ended.',
            self::STATUS_SUSPENDED => 'Your workspace is suspended. Please settle your subscription.',
            self::STATUS_CANCELED => 'Your subscription was canceled. Reactivate it to continue.',
            default => 'Your workspace is read-only.',
        };
    }

    public function activate(?\DateTimeInterface $periodEnd = null): void
    {
        $this->forceFill([
            'subscription_status' => self::STATUS_ACTIVE,
            'current_period_ends_at' => $periodEnd ?? now()->addMonth(),
            'grace_ends_at' => null,
            'suspended_at' => null,
        ])->save();
    }

    public function markPastDue(?int $graceDays = null): void
    {
        $this->forceFill([
            'subscription_status' => self::STATUS_PAST_DUE,
            'grace_ends_at' => now()->addDays($graceDays ?? (int) config('vecna.grace_days', 7)),
        ])->save();
    }

    public function suspend(): void
    {
        $this->forceFill([
            'subscription_status' => self::STATUS_SUSPENDED,
            'suspended_at' => now(),
        ])->save();
    }

    public function cancel(): void
    {
        $this->forceFill(['subscription_status' => self::STATUS_CANCELED])->save();
    }
}
