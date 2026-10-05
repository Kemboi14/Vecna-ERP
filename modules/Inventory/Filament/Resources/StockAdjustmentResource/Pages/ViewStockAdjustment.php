<?php

namespace Modules\Inventory\Filament\Resources\StockAdjustmentResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;
use Modules\Inventory\Filament\Concerns\PostsStockDocuments;
use Modules\Inventory\Filament\Resources\StockAdjustmentResource;
use Modules\Inventory\Models\StockAdjustment;
use Modules\Inventory\Services\InventoryService;

class ViewStockAdjustment extends ViewRecord
{
    use PostsStockDocuments;

    protected static string $resource = StockAdjustmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->workflowAction(
                'post', 'Post adjustment', 'Post this stock adjustment?',
                'Stock quantities change immediately and the value difference is posted to the ledger. Posted adjustments cannot be edited.',
                fn (StockAdjustment $record) => app(InventoryService::class)->postAdjustment($record),
                fn () => $this->getRecord()->isDraft() && StockAdjustmentResource::canEdit($this->getRecord()),
            ),
            Actions\EditAction::make(),
        ];
    }
}
