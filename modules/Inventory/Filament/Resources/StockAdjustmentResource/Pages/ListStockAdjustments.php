<?php

namespace Modules\Inventory\Filament\Resources\StockAdjustmentResource\Pages;

use Modules\Inventory\Filament\Resources\StockAdjustmentResource;
use Filament\Resources\Pages\ListRecords;

class ListStockAdjustments extends ListRecords
{
    protected static string $resource = StockAdjustmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\CreateAction::make(),
        ];
    }
}
