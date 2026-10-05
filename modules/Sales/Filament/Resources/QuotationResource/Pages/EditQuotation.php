<?php

namespace Modules\Sales\Filament\Resources\QuotationResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Modules\Sales\Filament\Resources\QuotationResource;
use Modules\Sales\Filament\Support\DocumentForm;
use Modules\Sales\Filament\Support\Workflow;
use Modules\Sales\Services\QuotationService;

class EditQuotation extends EditRecord
{
    protected static string $resource = QuotationResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['issue_date'] = $this->record->issue_date?->toDateString();
        $data['valid_until'] = $this->record->valid_until?->toDateString();
        $data['lines'] = DocumentForm::linesState($this->record->items);

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $quotation = Workflow::run(
            fn () => app(QuotationService::class)->update($record, Arr::except($data, ['lines']), array_values($data['lines'] ?? [])),
            'Quotation updated',
        );

        if (! $quotation) {
            $this->halt();
        }

        return $quotation;
    }

    protected function getSavedNotification(): ?\Filament\Notifications\Notification
    {
        return null;
    }

    protected function getRedirectUrl(): ?string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\ViewAction::make(),
            Actions\Action::make('deleteDraft')
                ->label('Delete draft')
                ->color('danger')
                ->icon('heroicon-o-trash')
                ->requiresConfirmation()
                ->action(function () {
                    if (Workflow::run(fn () => app(QuotationService::class)->delete($this->record), 'Quotation deleted')) {
                        $this->redirect(QuotationResource::getUrl('index'));
                    }
                }),
        ];
    }
}
