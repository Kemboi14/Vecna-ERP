<?php

namespace Modules\Core\Services;

use Carbon\Carbon;
use Modules\Core\Models\Tenant;
use Modules\Core\Models\SubscriptionPlan;

class SubscriptionService
{
    /**
     * Check if tenant has access to a specific module
     */
    public function hasModuleAccess(Tenant $tenant, string $module): bool
    {
        // First check if tenant is active and not suspended
        if (!$this->isSubscriptionActive($tenant)) {
            return false;
        }

        $plan = $tenant->plan;
        if (!$plan) {
            return false;
        }

        $features = $plan->features ?? [];
        $modules = $features['modules'] ?? [];

        return $modules[$module] ?? false;
    }

    /**
     * Check if tenant has access to a specific feature
     */
    public function hasFeatureAccess(Tenant $tenant, string $feature): bool
    {
        if (!$this->isSubscriptionActive($tenant)) {
            return false;
        }

        $plan = $tenant->plan;
        if (!$plan) {
            return false;
        }

        $planFeatures = $plan->features ?? [];
        $features = $planFeatures['features'] ?? [];

        return $features[$feature] ?? false;
    }

    /**
     * Check if tenant is within resource limit
     */
    public function isWithinLimit(Tenant $tenant, string $resource, int $currentCount): bool
    {
        if (!$this->isSubscriptionActive($tenant)) {
            return false;
        }

        $plan = $tenant->plan;
        if (!$plan) {
            return false;
        }

        $features = $plan->features ?? [];
        $limit = $features[$resource] ?? 0;

        // -1 means unlimited
        if ($limit === -1) {
            return true;
        }

        return $currentCount < $limit;
    }

    /**
     * Get resource limit for tenant
     */
    public function getLimit(Tenant $tenant, string $resource): int
    {
        $plan = $tenant->plan;
        if (!$plan) {
            return 0;
        }

        $features = $plan->features ?? [];
        return $features[$resource] ?? 0;
    }

    /**
     * Check if subscription is active and paid
     */
    public function isSubscriptionActive(Tenant $tenant): bool
    {
        // Check if tenant is active
        if (!$tenant->is_active) {
            return false;
        }

        $status = $tenant->subscription_status ?? 'active';

        // Suspended or canceled subscriptions are not active
        if (in_array($status, ['suspended', 'canceled'], true)) {
            return false;
        }

        // Check if in trial period
        if ($status === 'trialing') {
            if ($tenant->trial_ends_at && now()->greaterThan($tenant->trial_ends_at)) {
                // Trial expired - suspend tenant
                $this->suspendTenant($tenant, 'Trial period expired');
                return false;
            }
            return true;
        }

        // Check if payment is past due
        if ($status === 'past_due') {
            // Check if still in grace period
            if ($tenant->grace_ends_at && now()->lessThanOrEqualTo($tenant->grace_ends_at)) {
                return true; // Still in grace period
            }

            // Grace period expired - suspend tenant
            $this->suspendTenant($tenant, 'Payment past due - grace period expired');
            return false;
        }

        // Check if current period has ended
        if ($tenant->current_period_ends_at && now()->greaterThan($tenant->current_period_ends_at)) {
            // Payment period expired - mark as past due
            $this->markAsPastDue($tenant);
            return false;
        }

        return $status === 'active';
    }

    /**
     * Mark tenant as past due and set grace period
     */
    public function markAsPastDue(Tenant $tenant): void
    {
        $tenant->update([
            'subscription_status' => 'past_due',
            'grace_ends_at' => now()->addDays(7), // 7 days grace period
        ]);

        // TODO: Send payment reminder notification
        // event(new PaymentPastDueEvent($tenant));
    }

    /**
     * Suspend tenant for non-payment
     */
    public function suspendTenant(Tenant $tenant, string $reason = null): void
    {
        $tenant->update([
            'subscription_status' => 'suspended',
            'suspended_at' => now(),
            'data' => array_merge($tenant->data ?? [], [
                'suspension_reason' => $reason ?? 'Payment required',
                'suspended_by' => 'system',
            ]),
        ]);

        // TODO: Send suspension notification
        // event(new TenantSuspendedEvent($tenant));
    }

    /**
     * Reactivate tenant after payment
     */
    public function reactivateTenant(Tenant $tenant, Carbon $periodEndsAt = null): void
    {
        $plan = $tenant->plan;
        $billingPeriod = $plan->billing_period ?? 'monthly';

        $periodEnd = $periodEndsAt ?? $this->calculatePeriodEnd($billingPeriod);

        $tenant->update([
            'subscription_status' => 'active',
            'current_period_ends_at' => $periodEnd,
            'grace_ends_at' => null,
            'suspended_at' => null,
            'is_active' => true,
        ]);

        // TODO: Send reactivation notification
        // event(new TenantReactivatedEvent($tenant));
    }

    /**
     * Process payment and extend subscription
     */
    public function processPayment(Tenant $tenant, float $amount): bool
    {
        $plan = $tenant->plan;
        
        if (!$plan) {
            return false;
        }

        // Verify payment amount
        if ($amount < $plan->price) {
            return false;
        }

        // Extend subscription period
        $billingPeriod = $plan->billing_period ?? 'monthly';
        $periodEnd = $this->calculatePeriodEnd($billingPeriod);

        $tenant->update([
            'subscription_status' => 'active',
            'current_period_ends_at' => $periodEnd,
            'grace_ends_at' => null,
            'suspended_at' => null,
            'is_active' => true,
        ]);

        return true;
    }

    /**
     * Calculate period end date based on billing period
     */
    protected function calculatePeriodEnd(string $billingPeriod): Carbon
    {
        return match ($billingPeriod) {
            'yearly' => now()->addYear(),
            'quarterly' => now()->addMonths(3),
            'monthly' => now()->addMonth(),
            default => now()->addMonth(),
        };
    }

    /**
     * Start trial period for tenant
     */
    public function startTrial(Tenant $tenant, int $days = 14): void
    {
        $tenant->update([
            'subscription_status' => 'trialing',
            'trial_ends_at' => now()->addDays($days),
            'is_active' => true,
        ]);
    }

    /**
     * Change tenant's subscription plan
     */
    public function changePlan(Tenant $tenant, SubscriptionPlan $newPlan): bool
    {
        // Check if subscription is active
        if (!$this->isSubscriptionActive($tenant)) {
            return false;
        }

        $tenant->update([
            'plan_id' => $newPlan->id,
        ]);

        // TODO: Handle prorated billing
        // TODO: Send plan change notification

        return true;
    }

    /**
     * Get subscription status details
     */
    public function getSubscriptionStatus(Tenant $tenant): array
    {
        $status = $tenant->subscription_status ?? 'inactive';
        $plan = $tenant->plan;

        return [
            'status' => $status,
            'is_active' => $this->isSubscriptionActive($tenant),
            'plan_name' => $plan?->name,
            'plan_slug' => $plan?->slug,
            'trial_ends_at' => $tenant->trial_ends_at,
            'current_period_ends_at' => $tenant->current_period_ends_at,
            'grace_ends_at' => $tenant->grace_ends_at,
            'suspended_at' => $tenant->suspended_at,
            'days_until_suspension' => $this->getDaysUntilSuspension($tenant),
        ];
    }

    /**
     * Get days until suspension (for past due status)
     */
    protected function getDaysUntilSuspension(Tenant $tenant): ?int
    {
        if ($tenant->subscription_status !== 'past_due' || !$tenant->grace_ends_at) {
            return null;
        }

        $diff = now()->diffInDays($tenant->grace_ends_at, false);
        return max(0, (int) $diff);
    }

    // Legacy methods - keep for backward compatibility
    public function assignPlan(Tenant $tenant, SubscriptionPlan $plan): void
    {
        $tenant->update([
            'plan_id' => $plan->id,
        ]);
    }

    public function canUseFeature(Tenant $tenant, string $feature): bool
    {
        return $this->hasFeatureAccess($tenant, $feature);
    }

    public function getFeatureLimit(Tenant $tenant, string $feature): int
    {
        return $this->getLimit($tenant, $feature);
    }
}
