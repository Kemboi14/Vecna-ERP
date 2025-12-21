<?php

namespace App\Filament\Resources\AttendanceRecordResource\Pages;

use App\Filament\Resources\AttendanceRecordResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListAttendanceRecords extends ListRecords
{
    protected static string $resource = AttendanceRecordResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('Record Attendance'),
        ];
    }
    
    protected function getHeaderWidgets(): array
    {
        return [
            AttendanceRecordResource\Widgets\AttendanceStatsOverview::class,
        ];
    }
}
