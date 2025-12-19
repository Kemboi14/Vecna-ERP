<?php

namespace Modules\Purchasing\Filament\Resources\PurchaseOrderResource\Pages;

use Modules\Purchasing\Filament\Resources\PurchaseOrderResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePurchaseOrder extends CreateRecord
{
    protected static string $resource = PurchaseOrderResource::class;
}
