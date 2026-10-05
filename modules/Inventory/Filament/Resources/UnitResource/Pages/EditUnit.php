<?php

namespace Modules\Inventory\Filament\Resources\UnitResource\Pages;

use Modules\Inventory\Filament\Resources\UnitResource;
use Filament\Resources\Pages\EditRecord;

class EditUnit extends EditRecord
{
    protected static string $resource = UnitResource::class;

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
