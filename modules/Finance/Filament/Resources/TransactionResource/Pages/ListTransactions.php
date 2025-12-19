<?php

namespace Modules\Finance\Filament\Resources\TransactionResource\Pages;

use Modules\Finance\Filament\Resources\TransactionResource;
use Filament\Resources\Pages\ListRecords;

class ListTransactions extends ListRecords
{
    protected static string $resource = TransactionResource::class;
}
