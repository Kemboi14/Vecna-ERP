<?php

namespace Modules\CRM\Services;

use Illuminate\Support\Collection;
use Modules\CRM\Models\Customer;
use Modules\CRM\Models\Lead;

/**
 * Small read-side helpers for CRM dashboards.
 */
class CRMService
{
    /** @return array{open: int, won_this_month: int, pipeline_value: float, overdue_follow_ups: int} */
    public function leadSummary(): array
    {
        return [
            'open' => Lead::query()->whereNotIn('status', ['won', 'lost'])->count(),
            'won_this_month' => Lead::query()->where('status', 'won')->where('converted_at', '>=', now()->startOfMonth())->count(),
            'pipeline_value' => (float) Lead::query()->whereNotIn('status', ['won', 'lost'])->sum('estimated_value'),
            'overdue_follow_ups' => Lead::query()->whereNotIn('status', ['won', 'lost'])->whereDate('next_follow_up', '<', today())->count(),
        ];
    }

    /** Customers whose balance exceeds their credit limit. */
    public function customersOverLimit(): Collection
    {
        return Customer::query()->active()->whereNotNull('credit_limit')->get()
            ->filter(fn (Customer $customer) => $customer->balance() > (float) $customer->credit_limit)
            ->values();
    }
}
