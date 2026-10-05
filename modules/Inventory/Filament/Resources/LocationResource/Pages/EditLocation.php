<?php

namespace Modules\Inventory\Filament\Resources\LocationResource\Pages;

use Modules\Inventory\Filament\Resources\LocationResource;
use Filament\Resources\Pages\EditRecord;

class EditLocation extends EditRecord
{
    protected static string $resource = LocationResource::class;

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
