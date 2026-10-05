<?php

namespace Modules\Purchasing\Filament\Resources\BillResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Modules\Purchasing\Filament\Resources\BillResource;

class ListBills extends ListRecords
{
    protected static string $resource = BillResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()->label('Enter supplier bill')];
    }
}
