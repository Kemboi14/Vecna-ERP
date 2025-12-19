<?php

namespace Modules\Finance\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Modules\Finance\Services\FinancialReportingService;
use Modules\Finance\Services\VatCalculationService;
use Carbon\Carbon;

class FinancialOverview extends BaseWidget
{
    protected FinancialReportingService $service;

    public function __construct()
    {
        $this->service = new FinancialReportingService(app(VatCalculationService::class));
    }

    protected function getStats(): array
    {
        $startOfMonth = Carbon::now()->startOfMonth();
        $endOfMonth = Carbon::now()->endOfMonth();

        $metrics = $this->service->getSummary($startOfMonth, $endOfMonth);

        return [
            Stat::make('Monthly Revenue', 'KES ' . number_format($metrics['total_revenue'], 2))
                ->description('Total income this month')
                ->descriptionIcon('heroicon-m-arrow-trending-up')
                ->color('success'),
            Stat::make('Monthly Expenses', 'KES ' . number_format($metrics['total_expenses'], 2))
                ->description('Total operational costs')
                ->descriptionIcon('heroicon-m-arrow-trending-down')
                ->color('danger'),
            Stat::make('Net Profit', 'KES ' . number_format($metrics['net_profit'], 2))
                ->description('Revenue minus expenses')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color($metrics['net_profit'] >= 0 ? 'success' : 'danger'),
        ];
    }
}
