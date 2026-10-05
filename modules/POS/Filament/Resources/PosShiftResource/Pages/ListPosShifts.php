<?php

namespace Modules\POS\Filament\Resources\PosShiftResource\Pages;

use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Modules\POS\Filament\Resources\PosShiftResource;

class ListPosShifts extends ListRecords
{
    protected static string $resource = PosShiftResource::class;

    protected function getHeaderActions(): array
    {
        return [PosShiftResource::openAction(Action::class)];
    }
}
