<?php

namespace Modules\Sales\Filament\Resources\OrderResource\Pages;

use Modules\Sales\Filament\Resources\OrderResource;
use Filament\Resources\Pages\EditRecord;

class EditOrder extends EditRecord
{
    protected static string $resource = OrderResource::class;
}
