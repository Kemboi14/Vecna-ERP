<?php

namespace Modules\Purchasing\Filament\Resources\PurchaseOrderResource\Pages;

use Modules\Purchasing\Filament\Resources\PurchaseOrderResource;
use Filament\Resources\Pages\ListRecords;

class ListPurchaseOrders extends ListRecords
{
    protected static string $resource = PurchaseOrderResource::class;
}
