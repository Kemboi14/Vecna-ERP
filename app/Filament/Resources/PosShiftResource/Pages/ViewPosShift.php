<?php

namespace App\Filament\Resources\PosShiftResource\Pages;

use App\Filament\Resources\PosShiftResource;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewPosShift extends ViewRecord
{
    protected static string $resource = PosShiftResource::class;
    
    protected function getHeaderActions(): array
    {
        return [
            Actions\EditAction::make(),
        ];
    }
}
