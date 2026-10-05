<?php

namespace Modules\Inventory\Filament\Resources\UnitResource\Pages;

use Modules\Inventory\Filament\Resources\UnitResource;
use Filament\Resources\Pages\ListRecords;

class ListUnits extends ListRecords
{
    protected static string $resource = UnitResource::class;

    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\CreateAction::make(),
        ];
    }
}
