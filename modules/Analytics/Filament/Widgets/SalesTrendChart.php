<?php

namespace Modules\Analytics\Filament\Widgets;

use Filament\Widgets\ChartWidget;
use Modules\Sales\Models\Order;
use Illuminate\Support\Facades\DB;

class SalesTrendChart extends ChartWidget
{
    protected static ?string $heading = 'Sales Trend (Last 7 Days)';
    protected static ?int $sort = 2;

    protected function getData(): array
    {
        try {
            $data = Order::select(
                DB::raw('DATE(created_at) as date'),
                DB::raw('SUM(total) as total')
            )
                ->where('created_at', '>=', now()->subDays(7))
                ->groupBy('date')
                ->orderBy('date')
                ->get();

            return [
                'datasets' => [
                    [
                        'label' => 'Daily Sales (KES)',
                        'data' => $data->pluck('total')->toArray(),
                        'borderColor' => '#10b981',
                        'backgroundColor' => 'rgba(16, 185, 129, 0.1)',
                    ],
                ],
                'labels' => $data->pluck('date')->map(fn($date) => 
                    \Carbon\Carbon::parse($date)->format('M d')
                )->toArray(),
            ];
        } catch (\Exception $e) {
            return [
                'datasets' => [
                    [
                        'label' => 'Daily Sales (KES)',
                        'data' => [0, 0, 0, 0, 0, 0, 0],
                        'borderColor' => '#9ca3af',
                        'backgroundColor' => 'rgba(156, 163, 175, 0.1)',
                    ],
                ],
                'labels' => ['', '', '', '', '', '', ''],
            ];
        }
    }

    protected function getType(): string
    {
        return 'line';
    }
}
