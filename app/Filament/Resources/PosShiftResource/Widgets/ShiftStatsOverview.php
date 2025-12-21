<?php

namespace App\Filament\Resources\PosShiftResource\Widgets;

use Modules\POS\Models\PosShift;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;

class ShiftStatsOverview extends BaseWidget
{
    protected function getStats(): array
    {
        $today = now()->startOfDay();
        
        $todayShifts = PosShift::whereDate('started_at', $today)->get();
        $openShifts = PosShift::where('status', 'open')->count();
        $todaySales = $todayShifts->sum('total_sales');
        $todayTransactions = $todayShifts->sum('transactions_count');
        
        return [
            Stat::make('Open Shifts', $openShifts)
                ->description('Currently active')
                ->descriptionIcon('heroicon-o-clock')
                ->color('warning'),
            
            Stat::make('Today\'s Sales', 'KES ' . number_format($todaySales, 2))
                ->description('From ' . $todayShifts->count() . ' shifts')
                ->descriptionIcon('heroicon-o-currency-dollar')
                ->color('success'),
            
            Stat::make('Transactions Today', $todayTransactions)
                ->description('Total transactions')
                ->descriptionIcon('heroicon-o-shopping-cart')
                ->color('info'),
        ];
    }
}
