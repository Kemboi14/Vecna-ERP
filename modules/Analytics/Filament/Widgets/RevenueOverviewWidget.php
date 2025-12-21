<?php

namespace Modules\Analytics\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Modules\Sales\Models\Order;
use Modules\Sales\Models\Invoice;
use Modules\CRM\Models\Customer;
use Modules\Inventory\Models\Product;

class RevenueOverviewWidget extends BaseWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        try {
            $todayRevenue = Invoice::whereDate('created_at', today())
                ->where('status', 'paid')
                ->sum('total');

            $monthRevenue = Invoice::whereMonth('created_at', now()->month)
                ->whereYear('created_at', now()->year)
                ->where('status', 'paid')
                ->sum('total');

            $yearRevenue = Invoice::whereYear('created_at', now()->year)
                ->where('status', 'paid')
                ->sum('total');

            $pendingOrders = Order::where('status', 'pending')->count();

            return [
                Stat::make('Today\'s Revenue', 'KES ' . number_format($todayRevenue, 2))
                    ->description('Total revenue today')
                    ->descriptionIcon('heroicon-m-banknotes')
                    ->color('success')
                    ->chart([7, 3, 4, 5, 6, 3, 5, 3]),

                Stat::make('This Month', 'KES ' . number_format($monthRevenue, 2))
                    ->description('Monthly revenue')
                    ->descriptionIcon('heroicon-m-arrow-trending-up')
                    ->color('success'),

                Stat::make('This Year', 'KES ' . number_format($yearRevenue, 2))
                    ->description('Yearly revenue')
                    ->descriptionIcon('heroicon-m-chart-bar')
                    ->color('info'),

                Stat::make('Pending Orders', $pendingOrders)
                    ->description('Awaiting processing')
                    ->descriptionIcon('heroicon-m-clock')
                    ->color('warning'),
            ];
        } catch (\Exception $e) {
            return [
                Stat::make('Today\'s Revenue', 'KES 0.00')
                    ->description('No data available')
                    ->color('gray'),
                Stat::make('This Month', 'KES 0.00')
                    ->description('No data available')
                    ->color('gray'),
                Stat::make('This Year', 'KES 0.00')
                    ->description('No data available')
                    ->color('gray'),
                Stat::make('Pending Orders', '0')
                    ->description('No data available')
                    ->color('gray'),
            ];
        }
    }
}
