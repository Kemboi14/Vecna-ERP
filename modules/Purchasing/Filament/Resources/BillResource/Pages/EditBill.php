<?php

namespace Modules\Purchasing\Filament\Resources\BillResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Purchasing\Filament\Concerns\InteractsWithPurchasing;
use Modules\Purchasing\Filament\Resources\BillResource;
use Modules\Purchasing\Services\BillService;

class EditBill extends EditRecord
{
    use InteractsWithPurchasing;

    protected static string $resource = BillResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return BillResource::fillData($this->getRecord(), $data);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $lines = $data['lines'] ?? [];
        unset($data['lines']);

        return $this->attempt(fn () => app(BillService::class)->save($data, $lines, $record), halt: true);
    }

    protected function getRedirectUrl(): ?string
    {
        return BillResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\ViewAction::make(),
            Actions\DeleteAction::make()->label('Delete draft'),
        ];
    }
}
