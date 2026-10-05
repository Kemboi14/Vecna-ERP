<?php

namespace Modules\Inventory\Filament\Resources\LocationResource\Pages;

use Modules\Inventory\Filament\Resources\LocationResource;
use Filament\Resources\Pages\ListRecords;

class ListLocations extends ListRecords
{
    protected static string $resource = LocationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\CreateAction::make(),
        ];
    }
}
