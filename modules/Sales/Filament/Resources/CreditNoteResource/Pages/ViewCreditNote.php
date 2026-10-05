<?php

namespace Modules\Sales\Filament\Resources\CreditNoteResource\Pages;

use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Pages\ViewRecord;
use Modules\Sales\Filament\Resources\CreditNoteResource;
use Modules\Sales\Filament\Support\Workflow;
use Modules\Sales\Models\CreditNote;
use Modules\Sales\Services\CreditNoteService;

/**
 * @property CreditNote $record
 */
class ViewCreditNote extends ViewRecord
{
    protected static string $resource = CreditNoteResource::class;

    public function getTitle(): string
    {
        return 'Credit note ' . $this->record->number;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('void')
                ->label('Void')
                ->icon('heroicon-o-no-symbol')
                ->color('danger')
                ->visible(fn () => ! $this->record->isVoid() && Workflow::canApprove())
                ->requiresConfirmation()
                ->modalDescription('Voiding reverses the credit in the ledger, the VAT register and any restocked goods, and re-opens the invoice balance.')
                ->form([Forms\Components\Textarea::make('reason')->required()->maxLength(255)])
                ->action(function (array $data) {
                    if (Workflow::run(fn () => app(CreditNoteService::class)->void($this->record, $data['reason']), 'Credit note voided')) {
                        $this->record = $this->record->fresh();
                        $this->fillForm();
                    }
                }),

            Actions\Action::make('pdf')
                ->label('PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->url(fn () => route('sales.pdf.credit-note', ['creditNote' => $this->record]), shouldOpenInNewTab: true),
        ];
    }
}
