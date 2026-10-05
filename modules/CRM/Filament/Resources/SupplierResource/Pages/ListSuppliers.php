<?php

namespace Modules\CRM\Filament\Resources\SupplierResource\Pages;

use Modules\CRM\Filament\Resources\SupplierResource;
use Filament\Resources\Pages\ListRecords;

class ListSuppliers extends ListRecords
{
    protected static string $resource = SupplierResource::class;

    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\CreateAction::make(),
        ];
    }
}
