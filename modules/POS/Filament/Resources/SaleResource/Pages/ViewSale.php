<?php

namespace Modules\POS\Filament\Resources\SaleResource\Pages;

use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Modules\POS\Filament\Resources\SaleResource;

class ViewSale extends ViewRecord
{
    protected static string $resource = SaleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            SaleResource::receiptAction(Action::class),
            SaleResource::voidAction(Action::class)->after(fn () => $this->record->refresh()),
            SaleResource::refundAction(Action::class)->after(fn () => $this->record->refresh()->load('items')),
        ];
    }
}
