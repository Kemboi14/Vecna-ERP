<?php

namespace Modules\Inventory\Filament\Resources\StockAdjustmentResource\Pages;

use Modules\Inventory\Filament\Resources\StockAdjustmentResource;
use Filament\Resources\Pages\EditRecord;

class EditStockAdjustment extends EditRecord
{
    protected static string $resource = StockAdjustmentResource::class;

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
