<?php

namespace Modules\Sales\Filament\Resources\QuotationResource\Pages;

use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Pages\ViewRecord;
use Modules\Sales\Filament\Resources\InvoiceResource;
use Modules\Sales\Filament\Resources\OrderResource;
use Modules\Sales\Filament\Resources\QuotationResource;
use Modules\Sales\Filament\Support\Workflow;
use Modules\Sales\Models\Quotation;
use Modules\Sales\Services\QuotationService;

/**
 * @property Quotation $record
 */
class ViewQuotation extends ViewRecord
{
    protected static string $resource = QuotationResource::class;

    public function getTitle(): string
    {
        return 'Quotation ' . $this->record->number;
    }

    protected function getHeaderActions(): array
    {
        $service = fn () => app(QuotationService::class);
        $status = fn () => $this->record->status;

        return [
            Actions\EditAction::make()->visible(fn () => QuotationResource::canEdit($this->record)),

            Actions\Action::make('send')
                ->label('Mark as sent')
                ->icon('heroicon-o-paper-airplane')
                ->visible(fn () => $status() === Quotation::STATUS_DRAFT && Workflow::canManage())
                ->requiresConfirmation()
                ->modalDescription('The customer details are captured on the quotation and it can no longer be edited.')
                ->action(fn () => Workflow::run(fn () => $service()->send($this->record), 'Quotation marked as sent') && $this->refreshRecord()),

            Actions\Action::make('accept')
                ->label('Accepted')
                ->icon('heroicon-o-hand-thumb-up')
                ->color('success')
                ->visible(fn () => $status() === Quotation::STATUS_SENT && Workflow::canManage())
                ->requiresConfirmation()
                ->action(fn () => Workflow::run(fn () => $service()->accept($this->record), 'Quotation accepted') && $this->refreshRecord()),

            Actions\Action::make('decline')
                ->label('Declined')
                ->icon('heroicon-o-hand-thumb-down')
                ->color('danger')
                ->visible(fn () => in_array($status(), [Quotation::STATUS_SENT, Quotation::STATUS_ACCEPTED], true) && Workflow::canManage())
                ->form([Forms\Components\TextInput::make('reason')->label('Reason (optional)')->maxLength(255)])
                ->action(fn (array $data) => Workflow::run(fn () => $service()->decline($this->record, $data['reason'] ?? null), 'Quotation declined') && $this->refreshRecord()),

            Actions\Action::make('expire')
                ->label('Mark expired')
                ->icon('heroicon-o-clock')
                ->color('gray')
                ->visible(fn () => in_array($status(), [Quotation::STATUS_DRAFT, Quotation::STATUS_SENT], true) && Workflow::canManage())
                ->requiresConfirmation()
                ->action(fn () => Workflow::run(fn () => $service()->expire($this->record), 'Quotation expired') && $this->refreshRecord()),

            Actions\Action::make('toOrder')
                ->label('Convert to order')
                ->icon('heroicon-o-shopping-cart')
                ->color('primary')
                ->visible(fn () => $this->record->canBeConverted() && Workflow::canManage())
                ->requiresConfirmation()
                ->action(function () use ($service) {
                    if ($order = Workflow::run(fn () => $service()->convertToOrder($this->record), 'Sales order created')) {
                        $this->redirect(OrderResource::getUrl('view', ['record' => $order]));
                    }
                }),

            Actions\Action::make('toInvoice')
                ->label('Convert to invoice')
                ->icon('heroicon-o-document-text')
                ->color('success')
                ->visible(fn () => $this->record->canBeConverted() && Workflow::canManage())
                ->requiresConfirmation()
                ->modalDescription('A draft invoice is created with the quoted lines. Review and issue it from the invoice screen.')
                ->action(function () use ($service) {
                    if ($invoice = Workflow::run(fn () => $service()->convertToInvoice($this->record), 'Draft invoice created')) {
                        $this->redirect(InvoiceResource::getUrl('view', ['record' => $invoice]));
                    }
                }),

            Actions\Action::make('pdf')
                ->label('PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->url(fn () => route('sales.pdf.quotation', ['quotation' => $this->record]), shouldOpenInNewTab: true),
        ];
    }

    protected function refreshRecord(): bool
    {
        $this->record = $this->record->fresh();
        $this->fillForm();

        return true;
    }
}
