<?php

namespace Modules\Purchasing\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Modules\Core\Support\Money;
use Modules\Core\Support\Plan;
use Modules\Purchasing\Filament\Resources\BillResource;
use Modules\Purchasing\Models\Bill;

/**
 * Accounts payable at a glance: bills due this week, overdue payables, total owed.
 */
class PayablesOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 40;

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && Plan::allows('purchasing') && $user->can('purchasing.view');
    }

    protected function getStats(): array
    {
        $today = today();
        $weekEnd = $today->copy()->addDays(7);

        $dueSoon = Bill::query()->open()->whereDate('due_date', '>=', $today)->whereDate('due_date', '<=', $weekEnd);
        $overdue = Bill::query()->overdue($today);
        $open = Bill::query()->open();

        $dueCount = (clone $dueSoon)->count();
        $overdueCount = (clone $overdue)->count();

        return [
            Stat::make('Bills due this week', Money::format((clone $dueSoon)->sum('balance_due')))
                ->description($dueCount . ' ' . str('bill')->plural($dueCount) . ' due by ' . $weekEnd->format('d M Y'))
                ->icon('heroicon-o-calendar-days')
                ->color('warning')
                ->url(BillResource::getUrl('index')),
            Stat::make('Overdue payables', Money::format((clone $overdue)->sum('balance_due')))
                ->description($overdueCount . ' overdue ' . str('bill')->plural($overdueCount))
                ->icon('heroicon-o-exclamation-triangle')
                ->color($overdueCount > 0 ? 'danger' : 'success')
                ->url(BillResource::getUrl('index', ['tableFilters' => ['overdue' => ['isActive' => true]]])),
            Stat::make('Total owed to suppliers', Money::format($open->sum('balance_due')))
                ->description('Posted bills not yet paid')
                ->icon('heroicon-o-building-storefront'),
        ];
    }
}
