<?php

namespace Modules\Inventory\Filament\Resources\StockTransferResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;
use Modules\Inventory\Filament\Concerns\PostsStockDocuments;
use Modules\Inventory\Filament\Resources\StockTransferResource;
use Modules\Inventory\Models\StockTransfer;
use Modules\Inventory\Services\InventoryService;

class ViewStockTransfer extends ViewRecord
{
    use PostsStockDocuments;

    protected static string $resource = StockTransferResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->workflowAction(
                'complete', 'Complete transfer', 'Complete this transfer?',
                'The quantities move from the source to the destination location now. Completed transfers cannot be edited.',
                fn (StockTransfer $record) => app(InventoryService::class)->completeTransfer($record),
                fn () => StockTransferResource::canEdit($this->getRecord()),
            ),
            Actions\EditAction::make(),
        ];
    }
}
