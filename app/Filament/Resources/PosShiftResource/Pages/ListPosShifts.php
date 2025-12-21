<?php

namespace App\Filament\Resources\PosShiftResource\Pages;

use App\Filament\Resources\PosShiftResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Pages\Concerns\ExposesTableToWidgets;

class ListPosShifts extends ListRecords
{
    use ExposesTableToWidgets;
    
    protected static string $resource = PosShiftResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('Open New Shift'),
        ];
    }
    
    protected function getHeaderWidgets(): array
    {
        return [
            PosShiftResource\Widgets\ShiftStatsOverview::class,
        ];
    }
}
