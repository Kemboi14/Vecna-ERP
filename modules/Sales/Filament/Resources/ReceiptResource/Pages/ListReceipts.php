<?php

namespace Modules\Sales\Filament\Resources\ReceiptResource\Pages;

use Modules\Sales\Filament\Resources\ReceiptResource;
use Filament\Resources\Pages\ListRecords;

class ListReceipts extends ListRecords
{
    protected static string $resource = ReceiptResource::class;
}
