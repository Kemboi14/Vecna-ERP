<?php

namespace Modules\Purchasing\Filament\Resources\BillResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;
use Modules\Purchasing\Filament\Resources\BillResource;

class CreateBill extends CreateRecord
{
    protected static string $resource = BillResource::class;
}
