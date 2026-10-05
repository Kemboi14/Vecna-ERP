<?php

namespace Modules\Inventory\Filament\Resources\StockTransferResource\Pages;

use Modules\Inventory\Filament\Resources\StockTransferResource;
use Filament\Resources\Pages\ListRecords;

class ListStockTransfers extends ListRecords
{
    protected static string $resource = StockTransferResource::class;

    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\CreateAction::make(),
        ];
    }
}
