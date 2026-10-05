<?php

namespace Modules\Sales\Filament\Resources\OrderResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Modules\Sales\Filament\Resources\OrderResource;
use Modules\Sales\Filament\Support\DocumentForm;
use Modules\Sales\Filament\Support\Workflow;
use Modules\Sales\Services\OrderService;

class EditOrder extends EditRecord
{
    protected static string $resource = OrderResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['order_date'] = $this->record->order_date?->toDateString();
        $data['expected_delivery_date'] = $this->record->expected_delivery_date?->toDateString();
        $data['lines'] = DocumentForm::linesState($this->record->items);

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $order = Workflow::run(
            fn () => app(OrderService::class)->update($record, Arr::except($data, ['lines']), array_values($data['lines'] ?? [])),
            'Sales order updated',
        );

        if (! $order) {
            $this->halt();
        }

        return $order;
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
                    if (Workflow::run(fn () => app(OrderService::class)->delete($this->record), 'Sales order deleted')) {
                        $this->redirect(OrderResource::getUrl('index'));
                    }
                }),
        ];
    }
}
