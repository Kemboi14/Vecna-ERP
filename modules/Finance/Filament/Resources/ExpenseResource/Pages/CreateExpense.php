<?php

namespace Modules\Finance\Filament\Resources\ExpenseResource\Pages;

use Modules\Finance\Filament\Resources\ExpenseResource;
use Filament\Resources\Pages\CreateRecord;

class CreateExpense extends CreateRecord
{
    protected static string $resource = ExpenseResource::class;
}
