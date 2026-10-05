<?php

namespace Modules\Finance\Filament\Resources\VatTransactionResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Modules\Finance\Filament\Pages\VatReturn;
use Modules\Finance\Filament\Resources\VatTransactionResource;

class ListVatTransactions extends ListRecords
{
    protected static string $resource = VatTransactionResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\Action::make('return')->label('VAT return')->icon('heroicon-o-receipt-percent')->url(VatReturn::getUrl())];
    }
}
