<?php

namespace Modules\Finance\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Modules\Core\Support\Money;
use Modules\Finance\Services\FinancialReportingService;

/** This month's revenue, expenses and profit compared with last month (from the ledger). */
class FinancialOverview extends StatsOverviewWidget
{
    use VisibleToFinance;

    protected static ?int $sort = 11;
    protected ?string $heading = 'This month';

    protected function getStats(): array
    {
        $reports = app(FinancialReportingService::class);
        $now = $reports->summary(today()->startOfMonth(), today());
        $last = $reports->summary(today()->subMonthNoOverflow()->startOfMonth(), today()->subMonthNoOverflow()->endOfMonth());

        $change = function (float $current, float $previous): ?string {
            if ($previous == 0.0) {
                return null;
            }

            $pct = round(($current - $previous) / abs($previous) * 100, 1);

            return ($pct >= 0 ? '+' : '') . $pct . '% vs last month';
        };

        return [
            Stat::make('Revenue', Money::format($now['total_revenue']))
                ->description($change($now['total_revenue'], $last['total_revenue']))->color('success'),
            Stat::make('Expenses (incl. cost of sales)', Money::format($now['total_expenses']))
                ->description($change($now['total_expenses'], $last['total_expenses']))->color('danger'),
            Stat::make('Net profit', Money::format($now['net_profit']))
                ->description('Last month ' . Money::format($last['net_profit']))->color($now['net_profit'] >= 0 ? 'success' : 'danger'),
        ];
    }
}
