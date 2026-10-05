<?php

namespace Modules\Purchasing\Filament\Resources\GoodsReceivedResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Modules\Purchasing\Filament\Resources\GoodsReceivedResource;

class ListGoodsReceived extends ListRecords
{
    protected static string $resource = GoodsReceivedResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()->label('Receive goods')];
    }
}
