<?php

namespace Modules\Core\Services;

use App\Models\User;
use Modules\Core\Support\Plan;
use Modules\Inventory\Models\Location;

/**
 * Live usage counts inside the current tenant, checked against plan limits.
 */
class UsageTrackingService
{
    public function usage(string $limit): int
    {
        return match ($limit) {
            'max_users' => User::query()->where('is_active', true)->count(),
            'max_locations' => Location::query()->count(),
            'max_employees' => class_exists(\Modules\HR\Models\Employee::class)
                ? \Modules\HR\Models\Employee::query()->withoutGlobalScopes()->where('status', '!=', 'terminated')->count()
                : 0,
            default => 0,
        };
    }

    public function hasCapacity(string $limit): bool
    {
        return Plan::withinLimit($limit, $this->usage($limit));
    }

    /** @return array<string, array{used: int, limit: int|null}> */
    public function summary(): array
    {
        $summary = [];

        foreach (array_keys(config('vecna.plan_limits')) as $limit) {
            $summary[$limit] = ['used' => $this->usage($limit), 'limit' => Plan::limit($limit)];
        }

        return $summary;
    }
}
