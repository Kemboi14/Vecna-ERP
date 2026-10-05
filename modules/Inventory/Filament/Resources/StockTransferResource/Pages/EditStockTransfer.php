<?php

namespace Modules\Inventory\Filament\Resources\StockTransferResource\Pages;

use Modules\Inventory\Filament\Resources\StockTransferResource;
use Filament\Resources\Pages\EditRecord;

class EditStockTransfer extends EditRecord
{
    protected static string $resource = StockTransferResource::class;

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
