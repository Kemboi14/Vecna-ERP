<?php

namespace Modules\CRM\Filament\Resources\SupplierResource\Pages;

use Modules\CRM\Filament\Resources\SupplierResource;
use Filament\Resources\Pages\EditRecord;

class EditSupplier extends EditRecord
{
    protected static string $resource = SupplierResource::class;

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
