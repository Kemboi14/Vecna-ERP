<?php

namespace Modules\Analytics\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Modules\Inventory\Models\Product;
use Modules\Inventory\Models\Stock;

class InventoryAlertsWidget extends BaseWidget
{
    protected static ?int $sort = 3;
    protected static ?string $pollingInterval = '30s';

    protected function getStats(): array
    {
        try {
            $lowStock = Stock::where('quantity', '<=', 10)
                ->where('quantity', '>', 0)
                ->count();

            $outOfStock = Stock::where('quantity', '=', 0)->count();

            $totalProducts = Product::count();

            $inStock = Stock::where('quantity', '>', 10)->count();

            return [
                Stat::make('Low Stock', $lowStock)
                    ->description('Items running low')
                    ->descriptionIcon('heroicon-m-exclamation-triangle')
                    ->color('warning'),

                Stat::make('Out of Stock', $outOfStock)
                    ->description('Requires restock')
                    ->descriptionIcon('heroicon-m-x-circle')
                    ->color('danger'),

                Stat::make('In Stock', $inStock)
                    ->description('Adequate inventory')
                    ->descriptionIcon('heroicon-m-check-circle')
                    ->color('success'),

                Stat::make('Total Products', $totalProducts)
                    ->description('Catalog size')
                    ->descriptionIcon('heroicon-m-cube')
                    ->color('info'),
            ];
        } catch (\Exception $e) {
            return [
                Stat::make('Low Stock', '0')
                    ->description('No data available')
                    ->color('gray'),
                Stat::make('Out of Stock', '0')
                    ->description('No data available')
                    ->color('gray'),
                Stat::make('In Stock', '0')
                    ->description('No data available')
                    ->color('gray'),
                Stat::make('Total Products', '0')
                    ->description('No data available')
                    ->color('gray'),
            ];
        }
    }
}
