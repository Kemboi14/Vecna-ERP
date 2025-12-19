<?php

namespace Modules\Core\Services;

use Modules\Core\Models\Tenant;
use Modules\Core\Models\SubscriptionPlan;

class SubscriptionService
{
    public function assignPlan(Tenant $tenant, SubscriptionPlan $plan): void
    {
        $tenant->update([
            'plan_id' => $plan->id,
        ]);

        // Additional logic like resetting usage counters could go here
    }

    public function canUseFeature(Tenant $tenant, string $feature): bool
    {
        $plan = $tenant->plan;

        if (!$plan || !$plan->is_active) {
            return false;
        }

        $features = $plan->features ?? [];

        return isset($features[$feature]) && $features[$feature] === true;
    }

    public function getFeatureLimit(Tenant $tenant, string $feature): int
    {
        $plan = $tenant->plan;

        if (!$plan) {
            return 0;
        }

        $features = $plan->features ?? [];

        return $features[$feature] ?? 0;
    }
}
