<?php

namespace Modules\Purchasing\Filament\Resources\BillResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Modules\Purchasing\Filament\Resources\BillResource;

class EditBill extends EditRecord
{
    protected static string $resource = BillResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
