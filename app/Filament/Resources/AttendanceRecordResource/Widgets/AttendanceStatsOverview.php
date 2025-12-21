<?php

namespace App\Filament\Resources\AttendanceRecordResource\Widgets;

use Modules\HR\Models\AttendanceRecord;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class AttendanceStatsOverview extends BaseWidget
{
    protected function getStats(): array
    {
        $today = now()->startOfDay();
        
        $todayRecords = AttendanceRecord::whereDate('date', $today)->get();
        $present = $todayRecords->where('status', 'present')->count();
        $late = $todayRecords->where('status', 'late')->count();
        $absent = $todayRecords->where('status', 'absent')->count();
        
        return [
            Stat::make('Present Today', $present)
                ->description('On time employees')
                ->descriptionIcon('heroicon-o-check-circle')
                ->color('success'),
            
            Stat::make('Late Arrivals', $late)
                ->description('Late check-ins')
                ->descriptionIcon('heroicon-o-clock')
                ->color('warning'),
            
            Stat::make('Absent Today', $absent)
                ->description('Not checked in')
                ->descriptionIcon('heroicon-o-x-circle')
                ->color('danger'),
        ];
    }
}
