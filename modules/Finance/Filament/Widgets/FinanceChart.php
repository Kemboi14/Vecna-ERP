<?php

namespace Modules\Finance\Filament\Widgets;

use Filament\Widgets\ChartWidget;
use Modules\Finance\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class FinanceChart extends ChartWidget
{
    protected static ?string $heading = 'Revenue vs Expenses (Last 30 Days)';

    protected static ?string $maxHeight = '300px';

    protected function getData(): array
    {
        $days = [];
        $revenue = [];
        $expenses = [];

        for ($i = 29; $i >= 0; $i--) {
            $date = Carbon::now()->subDays($i)->toDateString();
            $days[] = Carbon::now()->subDays($i)->format('M d');

            $data = Transaction::whereDate('transaction_date', $date)
                ->select(
                    DB::raw("SUM(CASE WHEN type = 'credit' THEN amount ELSE 0 END) as rev"),
                    DB::raw("SUM(CASE WHEN type = 'debit' THEN amount ELSE 0 END) as exp")
                )->first();

            $revenue[] = (float) $data->rev;
            $expenses[] = (float) $data->exp;
        }

        return [
            'datasets' => [
                [
                    'label' => 'Revenue',
                    'data' => $revenue,
                    'borderColor' => '#10b981',
                    'backgroundColor' => 'rgba(16, 185, 129, 0.1)',
                ],
                [
                    'label' => 'Expenses',
                    'data' => $expenses,
                    'borderColor' => '#ef4444',
                    'backgroundColor' => 'rgba(239, 68, 68, 0.1)',
                ],
            ],
            'labels' => $days,
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
