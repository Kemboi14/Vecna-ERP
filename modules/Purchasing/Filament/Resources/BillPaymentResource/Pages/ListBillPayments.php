<?php

namespace Modules\Purchasing\Filament\Resources\BillPaymentResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Modules\Purchasing\Filament\Resources\BillPaymentResource;

class ListBillPayments extends ListRecords
{
    protected static string $resource = BillPaymentResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()->label('Pay supplier')];
    }
}
