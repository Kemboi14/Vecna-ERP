<?php

namespace Modules\Purchasing\Filament\Resources\GoodsReceivedResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Purchasing\Filament\Concerns\InteractsWithPurchasing;
use Modules\Purchasing\Filament\Resources\GoodsReceivedResource;
use Modules\Purchasing\Services\GoodsReceiptService;

class EditGoodsReceived extends EditRecord
{
    use InteractsWithPurchasing;

    protected static string $resource = GoodsReceivedResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return GoodsReceivedResource::fillData($this->getRecord(), $data);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $lines = $data['lines'] ?? [];
        unset($data['lines']);

        return $this->attempt(fn () => app(GoodsReceiptService::class)->save($data, $lines, $record), halt: true);
    }

    protected function getRedirectUrl(): ?string
    {
        return GoodsReceivedResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\ViewAction::make(),
            Actions\DeleteAction::make()->label('Delete draft'),
        ];
    }
}
