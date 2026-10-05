<?php

namespace Modules\Sales\Filament\Resources\ReceiptResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Modules\Sales\Filament\Resources\ReceiptResource;

class ListReceipts extends ListRecords
{
    protected static string $resource = ReceiptResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()->label('Record payment')];
    }
}
