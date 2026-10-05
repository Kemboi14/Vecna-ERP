<?php

namespace Modules\Finance\Filament\Widgets;

use Filament\Widgets\ChartWidget;
use Modules\Finance\Services\FinancialReportingService;

/** Revenue vs expenses for the last six months, from the ledger. */
class FinanceChart extends ChartWidget
{
    use VisibleToFinance;

    protected static ?int $sort = 13;
    protected static ?string $heading = 'Revenue vs expenses (6 months)';
    protected static ?string $maxHeight = '260px';

    protected function getData(): array
    {
        $reports = app(FinancialReportingService::class);
        $labels = $revenue = $expenses = [];

        for ($i = 5; $i >= 0; $i--) {
            $start = today()->startOfMonth()->subMonthsNoOverflow($i);
            $end = $i === 0 ? today() : $start->copy()->endOfMonth();
            $summary = $reports->summary($start, $end);
            $labels[] = $start->format('M Y');
            $revenue[] = $summary['total_revenue'];
            $expenses[] = $summary['total_expenses'];
        }

        return [
            'datasets' => [
                ['label' => 'Revenue', 'data' => $revenue, 'backgroundColor' => '#10b981'],
                ['label' => 'Expenses', 'data' => $expenses, 'backgroundColor' => '#f43f5e'],
            ],
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
