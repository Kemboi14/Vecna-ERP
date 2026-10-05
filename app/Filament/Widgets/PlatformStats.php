<?php

namespace App\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Modules\Core\Models\SubscriptionPayment;
use Modules\Core\Models\Tenant;

class PlatformStats extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $active = Tenant::query()->where('subscription_status', Tenant::STATUS_ACTIVE)->with('plan')->get();
        $mrr = $active->sum(fn (Tenant $t) => (float) ($t->plan?->price ?? 0));

        return [
            Stat::make('Paying workspaces', $active->count()),
            Stat::make('Monthly recurring revenue', 'KES ' . number_format($mrr)),
            Stat::make('On trial', Tenant::query()->where('subscription_status', Tenant::STATUS_TRIALING)->count()),
            Stat::make('Past due / suspended', Tenant::query()->whereIn('subscription_status', [Tenant::STATUS_PAST_DUE, Tenant::STATUS_SUSPENDED])->count())
                ->color('warning'),
            Stat::make('Collected this month', 'KES ' . number_format((float) SubscriptionPayment::query()
                ->where('status', SubscriptionPayment::STATUS_SUCCEEDED)->where('paid_at', '>=', now()->startOfMonth())->sum('amount'))),
        ];
    }
}
