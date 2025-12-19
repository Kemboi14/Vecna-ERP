<?php

namespace Modules\Sales\Filament\Resources\OrderResource\Pages;

use Modules\Sales\Filament\Resources\OrderResource;
use Filament\Resources\Pages\ListRecords;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;
}
