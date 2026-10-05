<?php

namespace Modules\Reports\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Modules\Core\Support\Money;
use Modules\Core\Support\Plan;
use Modules\Reports\Services\ReportService;

class SalesTodayWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    public static function canView(): bool
    {
        return Plan::allows('reports') && (bool) auth()->user()?->can('reports.view');
    }

    protected function getStats(): array
    {
        $service = app(ReportService::class);
        $branch = auth()->user()?->seesAllBranches() ? null : auth()->user()?->branch_id;
        $today = $service->salesSummary(today()->toDateString(), today()->toDateString(), $branch)['totals'];
        $month = $service->salesSummary(now()->startOfMonth()->toDateString(), today()->toDateString(), $branch)['totals'];

        return [
            Stat::make('Sales today', Money::format($today['gross']))->description($today['documents'] . ' sales · avg ' . Money::format($today['average_sale'])),
            Stat::make('Sales this month', Money::format($month['gross']))->description('Net of VAT ' . Money::format($month['net'])),
            Stat::make('Gross profit this month', Money::format($month['profit']))->description($month['margin'] . '% margin')
                ->color($month['margin'] >= 0 ? 'success' : 'danger'),
        ];
    }
}
