<?php

namespace Modules\POS\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Modules\POS\Models\Sale;
use Modules\POS\Models\SaleItem;
use Illuminate\Support\Facades\DB;

class POSSalesStatsWidget extends BaseWidget
{
    protected static ?int $sort = 1;
    protected static ?string $pollingInterval = '15s';

    protected function getStats(): array
    {
        try {
            // Today's sales
            $todaySales = Sale::whereDate('created_at', today())
                ->where('payment_status', 'paid')
                ->sum('payable_amount');

            $todayTransactions = Sale::whereDate('created_at', today())->count();

            // This week's sales
            $weekSales = Sale::whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()])
                ->where('payment_status', 'paid')
                ->sum('payable_amount');

            // This month's sales
            $monthSales = Sale::whereMonth('created_at', now()->month)
                ->whereYear('created_at', now()->year)
                ->where('payment_status', 'paid')
                ->sum('payable_amount');

            // Average transaction value today
            $avgTransaction = $todayTransactions > 0 ? $todaySales / $todayTransactions : 0;

            return [
                Stat::make('Today\'s Sales', 'KES ' . number_format($todaySales, 2))
                    ->description($todayTransactions . ' transactions')
                    ->descriptionIcon('heroicon-m-shopping-cart')
                    ->color('success')
                    ->chart([
                        Sale::whereDate('created_at', today()->subDays(6))->sum('payable_amount'),
                        Sale::whereDate('created_at', today()->subDays(5))->sum('payable_amount'),
                        Sale::whereDate('created_at', today()->subDays(4))->sum('payable_amount'),
                        Sale::whereDate('created_at', today()->subDays(3))->sum('payable_amount'),
                        Sale::whereDate('created_at', today()->subDays(2))->sum('payable_amount'),
                        Sale::whereDate('created_at', today()->subDays(1))->sum('payable_amount'),
                        $todaySales,
                    ]),

                Stat::make('This Week', 'KES ' . number_format($weekSales, 2))
                    ->description('Week to date')
                    ->descriptionIcon('heroicon-m-calendar')
                    ->color('primary'),

                Stat::make('This Month', 'KES ' . number_format($monthSales, 2))
                    ->description('Month to date')
                    ->descriptionIcon('heroicon-m-chart-bar')
                    ->color('info'),

                Stat::make('Avg Transaction', 'KES ' . number_format($avgTransaction, 2))
                    ->description('Today\'s average')
                    ->descriptionIcon('heroicon-m-calculator')
                    ->color('warning'),
            ];
        } catch (\Exception $e) {
            return [
                Stat::make('Today\'s Sales', 'KES 0.00')->description('No data')->color('gray'),
                Stat::make('This Week', 'KES 0.00')->description('No data')->color('gray'),
                Stat::make('This Month', 'KES 0.00')->description('No data')->color('gray'),
                Stat::make('Avg Transaction', 'KES 0.00')->description('No data')->color('gray'),
            ];
        }
    }
}
