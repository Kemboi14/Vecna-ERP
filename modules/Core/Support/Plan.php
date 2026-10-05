<?php

namespace Modules\Core\Support;

use Modules\Core\Models\SubscriptionPlan;
use Modules\Core\Models\Tenant;

/**
 * Subscription plan gating for the current tenant.
 */
final class Plan
{
    public static function current(): ?SubscriptionPlan
    {
        $tenant = tenant();

        if (! $tenant instanceof Tenant || ! $tenant->plan_id) {
            return null;
        }

        return self::$plans[$tenant->plan_id] ??= SubscriptionPlan::find($tenant->plan_id);
    }

    /** @var array<int, SubscriptionPlan|null> */
    private static array $plans = [];

    public static function flush(): void
    {
        self::$plans = [];
    }

    /** Whether a business module is included in the tenant's plan. Unknown plan = allow (e.g. during provisioning). */
    public static function allows(string $module): bool
    {
        if (! tenant()) {
            return true;
        }

        $plan = self::current();

        return $plan === null || $plan->features === null || $plan->includesModule($module);
    }

    /** Whether one more record fits within a plan limit (max_users, max_locations...). */
    public static function withinLimit(string $limit, int $currentCount): bool
    {
        $value = self::current()?->limit($limit);

        return $value === null || $value < 0 || $currentCount < $value;
    }

    public static function limit(string $limit): ?int
    {
        return self::current()?->limit($limit);
    }
}
