<?php

namespace Modules\Inventory\Filament\Resources\StockMovementResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Inventory\Filament\Resources\StockMovementResource;

class ListStockMovements extends ListRecords
{
    protected static string $resource = StockMovementResource::class;
}
