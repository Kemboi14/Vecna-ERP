<?php

namespace Modules\Core\Services;

use Modules\Core\Models\Tenant;

class UsageTrackingService
{
    public function recordUsage(Tenant $tenant, string $metric, int $increment = 1): void
    {
        $usage = $tenant->data['usage'] ?? [];
        $usage[$metric] = ($usage[$metric] ?? 0) + $increment;

        $tenant->update([
            'data' => array_merge($tenant->data ?? [], ['usage' => $usage]),
        ]);
    }

    public function getUsage(Tenant $tenant, string $metric): int
    {
        return $tenant->data['usage'][$metric] ?? 0;
    }

    public function hasCapacity(Tenant $tenant, string $metric): bool
    {
        $usage = $this->getUsage($tenant, $metric);
        $limit = app(SubscriptionService::class)->getFeatureLimit($tenant, $metric);

        if ($limit === -1) { // -1 could represent unlimited
            return true;
        }

        return $usage < $limit;
    }
}
