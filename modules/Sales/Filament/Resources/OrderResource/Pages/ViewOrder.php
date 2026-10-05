<?php

namespace Modules\Sales\Filament\Resources\OrderResource\Pages;

use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Pages\ViewRecord;
use Modules\Sales\Filament\Resources\InvoiceResource;
use Modules\Sales\Filament\Resources\OrderResource;
use Modules\Sales\Filament\Support\Workflow;
use Modules\Sales\Models\Order;
use Modules\Sales\Services\OrderService;

/**
 * @property Order $record
 */
class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    public function getTitle(): string
    {
        return 'Sales order ' . $this->record->number;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\EditAction::make()->visible(fn () => OrderResource::canEdit($this->record)),

            Actions\Action::make('confirm')
                ->label('Confirm order')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn () => $this->record->status === Order::STATUS_DRAFT && Workflow::canManage())
                ->requiresConfirmation()
                ->action(fn () => Workflow::run(fn () => app(OrderService::class)->confirm($this->record), 'Order confirmed') && $this->refreshRecord()),

            Actions\Action::make('invoice')
                ->label('Create invoice')
                ->icon('heroicon-o-document-text')
                ->color('primary')
                ->visible(fn () => $this->record->status === Order::STATUS_CONFIRMED && Workflow::canManage())
                ->requiresConfirmation()
                ->modalDescription('A draft invoice is created for the whole order. Review and issue it from the invoice screen.')
                ->action(function () {
                    if ($invoice = Workflow::run(fn () => app(OrderService::class)->convertToInvoice($this->record), 'Draft invoice created')) {
                        $this->redirect(InvoiceResource::getUrl('view', ['record' => $invoice]));
                    }
                }),

            Actions\Action::make('viewInvoice')
                ->label('View invoice')
                ->icon('heroicon-o-eye')
                ->color('gray')
                ->visible(fn () => $this->record->invoice_id !== null)
                ->url(fn () => InvoiceResource::getUrl('view', ['record' => $this->record->invoice_id])),

            Actions\Action::make('cancel')
                ->label('Cancel order')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->visible(fn () => in_array($this->record->status, [Order::STATUS_DRAFT, Order::STATUS_CONFIRMED], true) && Workflow::canManage())
                ->form([Forms\Components\Textarea::make('reason')->required()->maxLength(255)])
                ->action(fn (array $data) => Workflow::run(fn () => app(OrderService::class)->cancel($this->record, $data['reason']), 'Order cancelled') && $this->refreshRecord()),
        ];
    }

    protected function refreshRecord(): bool
    {
        $this->record = $this->record->fresh();
        $this->fillForm();

        return true;
    }
}
