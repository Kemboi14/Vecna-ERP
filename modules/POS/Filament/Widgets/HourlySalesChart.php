<?php

namespace Modules\POS\Filament\Widgets;

use Filament\Widgets\ChartWidget;
use Modules\POS\Models\Sale;
use Illuminate\Support\Facades\DB;

class HourlySalesChart extends ChartWidget
{
    protected static ?string $heading = 'Hourly Sales Today';
    protected static ?int $sort = 2;
    protected static ?string $pollingInterval = '30s';

    protected function getData(): array
    {
        try {
            $hours = [];
            $sales = [];

            for ($hour = 0; $hour < 24; $hour++) {
                $hours[] = str_pad($hour, 2, '0', STR_PAD_LEFT) . ':00';
                
                $amount = Sale::whereDate('created_at', today())
                    ->whereRaw('HOUR(created_at) = ?', [$hour])
                    ->where('payment_status', 'paid')
                    ->sum('payable_amount');
                
                $sales[] = $amount;
            }

            return [
                'datasets' => [
                    [
                        'label' => 'Sales (KES)',
                        'data' => $sales,
                        'borderColor' => '#10b981',
                        'backgroundColor' => 'rgba(16, 185, 129, 0.1)',
                        'fill' => true,
                    ],
                ],
                'labels' => $hours,
            ];
        } catch (\Exception $e) {
            return [
                'datasets' => [[
                    'label' => 'Sales',
                    'data' => array_fill(0, 24, 0),
                ]],
                'labels' => array_map(fn($h) => str_pad($h, 2, '0', STR_PAD_LEFT) . ':00', range(0, 23)),
            ];
        }
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getOptions(): array
    {
        return [
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                ],
            ],
        ];
    }
}
