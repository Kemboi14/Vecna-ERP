<?php

namespace Modules\Purchasing\Filament\Resources\PurchaseOrderResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Purchasing\Filament\Concerns\InteractsWithPurchasing;
use Modules\Purchasing\Filament\Resources\PurchaseOrderResource;
use Modules\Purchasing\Services\PurchaseOrderService;

class EditPurchaseOrder extends EditRecord
{
    use InteractsWithPurchasing;

    protected static string $resource = PurchaseOrderResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return PurchaseOrderResource::fillData($this->getRecord(), $data);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $lines = $data['lines'] ?? [];
        unset($data['lines']);

        return $this->attempt(fn () => app(PurchaseOrderService::class)->save($data, $lines, $record), halt: true);
    }

    protected function getRedirectUrl(): ?string
    {
        return PurchaseOrderResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\ViewAction::make(),
            Actions\DeleteAction::make()->label('Delete draft'),
        ];
    }
}
