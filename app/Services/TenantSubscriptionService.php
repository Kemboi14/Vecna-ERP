<?php

namespace App\Services;

use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class TenantSubscriptionService
{
    /**
     * Tenant subscription plan pricing (monthly in KES)
     */
    const PLAN_PRICING = [
        'bronze' => 5000,   // KES 5,000/month - Basic features
        'silver' => 15000,  // KES 15,000/month - Advanced features
        'gold' => 50000,    // KES 50,000/month - Premium features
    ];

    /**
     * Plan features and limits
     */
    const PLAN_FEATURES = [
        'trial' => [
            'max_users' => 1,
            'max_locations' => 1,
            'max_products' => 20,
            'max_transactions_per_month' => 50,
            'access_to_analytics' => false,
            'access_to_api' => false,
            'access_to_mobile_app' => false,
            'duration_days' => 14,
        ],
        'bronze' => [
            'max_users' => 3,
            'max_locations' => 1,
            'max_products' => 100,
            'max_transactions_per_month' => 500,
            'access_to_analytics' => false,
            'access_to_api' => false,
            'access_to_mobile_app' => false,
        ],
        'silver' => [
            'max_users' => 10,
            'max_locations' => 3,
            'max_products' => 500,
            'max_transactions_per_month' => 2000,
            'access_to_analytics' => true,
            'access_to_api' => false,
            'access_to_mobile_app' => true,
        ],
        'gold' => [
            'max_users' => -1, // Unlimited
            'max_locations' => -1, // Unlimited
            'max_products' => -1, // Unlimited
            'max_transactions_per_month' => -1, // Unlimited
            'access_to_analytics' => true,
            'access_to_api' => true,
            'access_to_mobile_app' => true,
        ],
    ];

    /**
     * Subscribe tenant to a plan
     */
    public function subscribe(Tenant $tenant, string $plan, string $frequency = 'monthly'): Tenant
    {
        if (!in_array($plan, ['bronze', 'silver', 'gold'])) {
            throw new \Exception('Invalid subscription plan');
        }

        $features = self::PLAN_FEATURES[$plan];
        $amount = $this->calculateSubscriptionAmount($plan, $frequency);
        $startDate = now();
        $endDate = $this->calculateEndDate($startDate, $frequency);

        $tenant->update([
            'subscription_plan' => $plan,
            'subscription_status' => 'active',
            'subscription_amount' => $amount,
            'subscription_frequency' => $frequency,
            'subscription_start_date' => $startDate,
            'subscription_end_date' => $endDate,
            'next_payment_due' => $endDate,
            'max_users' => $features['max_users'],
            'max_locations' => $features['max_locations'],
            'access_to_analytics' => $features['access_to_analytics'],
            'access_to_api' => $features['access_to_api'],
            'access_to_mobile_app' => $features['access_to_mobile_app'],
            'suspended_at' => null,
            'suspension_reason' => null,
        ]);

        return $tenant->fresh();
    }

    /**
     * Suspend tenant for non-payment
     */
    public function suspend(Tenant $tenant, string $reason = 'Payment overdue'): Tenant
    {
        $tenant->update([
            'subscription_status' => 'suspended',
            'suspended_at' => now(),
            'suspension_reason' => $reason,
        ]);

        return $tenant->fresh();
    }

    /**
     * Check and suspend overdue tenants (scheduled job)
     */
    public function suspendOverdueTenants(): int
    {
        $overdueTenants = Tenant::where('subscription_status', 'active')
            ->whereNotNull('next_payment_due')
            ->whereRaw('DATE_ADD(next_payment_due, INTERVAL payment_grace_days DAY) < ?', [now()])
            ->get();

        $count = 0;

        foreach ($overdueTenants as $tenant) {
            $daysOverdue = now()->diffInDays($tenant->next_payment_due);
            $this->suspend($tenant, "Payment overdue by {$daysOverdue} days. Please pay to restore access.");
            $count++;
        }

        return $count;
    }

    /**
     * Reactivate suspended tenant
     */
    public function reactivate(Tenant $tenant): Tenant
    {
        $tenant->update([
            'subscription_status' => 'active',
            'suspended_at' => null,
            'suspension_reason' => null,
        ]);

        return $tenant->fresh();
    }

    /**
     * Check if tenant has feature access
     */
    public function hasFeatureAccess(Tenant $tenant, string $feature): bool
    {
        if ($tenant->subscription_status !== 'active') {
            return false;
        }

        $plan = $tenant->subscription_plan;
        return self::PLAN_FEATURES[$plan][$feature] ?? false;
    }

    /**
     * Check if tenant can add more users
     */
    public function canAddUser(Tenant $tenant): bool
    {
        if ($tenant->subscription_status !== 'active') {
            return false;
        }

        if ($tenant->max_users === -1) {
            return true; // Unlimited
        }

        $currentUsers = \App\Models\User::where('tenant_id', $tenant->id)->count();
        return $currentUsers < $tenant->max_users;
    }

    /**
     * Check if tenant can add more locations
     */
    public function canAddLocation(Tenant $tenant): bool
    {
        if ($tenant->subscription_status !== 'active') {
            return false;
        }

        if ($tenant->max_locations === -1) {
            return true; // Unlimited
        }

        $currentLocations = \Modules\Inventory\Models\Location::count();
        return $currentLocations < $tenant->max_locations;
    }

    /**
     * Get plan limits
     */
    public function getPlanLimits(string $plan): array
    {
        return self::PLAN_FEATURES[$plan] ?? [];
    }

    /**
     * Calculate subscription amount
     */
    protected function calculateSubscriptionAmount(string $plan, string $frequency): float
    {
        $monthlyPrice = self::PLAN_PRICING[$plan];

        return match($frequency) {
            'monthly' => $monthlyPrice,
            'quarterly' => $monthlyPrice * 3 * 0.95, // 5% discount
            'annually' => $monthlyPrice * 12 * 0.85, // 15% discount
            default => $monthlyPrice,
        };
    }

    /**
     * Calculate end date
     */
    protected function calculateEndDate(Carbon $startDate, string $frequency): Carbon
    {
        return match($frequency) {
            'monthly' => $startDate->copy()->addMonth(),
            'quarterly' => $startDate->copy()->addMonths(3),
            'annually' => $startDate->copy()->addYear(),
            default => $startDate->copy()->addMonth(),
        };
    }

    /**
     * Upgrade/downgrade tenant plan
     */
    public function changePlan(Tenant $tenant, string $newPlan): Tenant
    {
        if (!in_array($newPlan, ['bronze', 'silver', 'gold'])) {
            throw new \Exception('Invalid subscription plan');
        }

        $features = self::PLAN_FEATURES[$newPlan];
        $newAmount = $this->calculateSubscriptionAmount($newPlan, $tenant->subscription_frequency);

        $tenant->update([
            'subscription_plan' => $newPlan,
            'subscription_amount' => $newAmount,
            'max_users' => $features['max_users'],
            'max_locations' => $features['max_locations'],
            'access_to_analytics' => $features['access_to_analytics'],
            'access_to_api' => $features['access_to_api'],
            'access_to_mobile_app' => $features['access_to_mobile_app'],
        ]);

        return $tenant->fresh();
    }
}
