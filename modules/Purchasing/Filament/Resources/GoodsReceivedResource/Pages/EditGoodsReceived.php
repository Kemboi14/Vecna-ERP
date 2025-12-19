<?php

namespace Modules\Purchasing\Filament\Resources\GoodsReceivedResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Modules\Purchasing\Filament\Resources\GoodsReceivedResource;

class EditGoodsReceived extends EditRecord
{
    protected static string $resource = GoodsReceivedResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
