<?php

namespace Modules\Sales\Filament\Resources\InvoiceResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Modules\Sales\Filament\Resources\InvoiceResource;
use Modules\Sales\Filament\Support\DocumentForm;
use Modules\Sales\Filament\Support\Workflow;
use Modules\Sales\Models\Invoice;
use Modules\Sales\Services\InvoiceService;

class EditInvoice extends EditRecord
{
    protected static string $resource = InvoiceResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['issue_date'] = $this->record->issue_date?->toDateString();
        $data['due_date'] = $this->record->due_date?->toDateString();
        $data['lines'] = DocumentForm::linesState($this->record->items);

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Invoice $record */
        $invoice = Workflow::run(
            fn () => app(InvoiceService::class)->saveDraft(Arr::except($data, ['lines']), array_values($data['lines'] ?? []), $record),
            'Draft invoice updated',
        );

        if (! $invoice) {
            $this->halt();
        }

        return $invoice;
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
                    if (Workflow::run(fn () => app(InvoiceService::class)->deleteDraft($this->record), 'Draft deleted')) {
                        $this->redirect(InvoiceResource::getUrl('index'));
                    }
                }),
        ];
    }
}
