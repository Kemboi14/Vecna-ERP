<?php

namespace Modules\Sales\Filament\Resources\ReceiptResource\Pages;

use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Pages\ViewRecord;
use Modules\Core\Support\Money;
use Modules\Sales\Filament\Resources\ReceiptResource;
use Modules\Sales\Filament\Support\Workflow;
use Modules\Sales\Models\Invoice;
use Modules\Sales\Models\Receipt;
use Modules\Sales\Services\PaymentService;

/**
 * @property Receipt $record
 */
class ViewReceipt extends ViewRecord
{
    protected static string $resource = ReceiptResource::class;

    public function getTitle(): string
    {
        return 'Receipt ' . $this->record->number;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('allocate')
                ->label('Apply credit to invoice')
                ->icon('heroicon-o-arrows-right-left')
                ->visible(fn () => ! $this->record->isVoid() && (float) $this->record->amount_unallocated > 0 && Workflow::canManage())
                ->form([
                    Forms\Components\Select::make('invoice_id')
                        ->label('Invoice')
                        ->options(fn () => ReceiptResource::openInvoiceOptions($this->record->customer_id))
                        ->required(),
                    Forms\Components\TextInput::make('amount')->numeric()->required()->minValue(0.01)->prefix('KES')
                        ->default(fn () => (float) $this->record->amount_unallocated)
                        ->helperText(fn () => 'Unallocated: ' . Money::format($this->record->amount_unallocated)),
                ])
                ->action(function (array $data) {
                    $done = Workflow::run(fn () => app(PaymentService::class)->allocate(
                        $this->record, Invoice::query()->findOrFail($data['invoice_id']), (float) $data['amount'],
                    ), 'Credit applied');

                    if ($done) {
                        $this->record = $this->record->fresh();
                        $this->fillForm();
                    }
                }),

            Actions\Action::make('void')
                ->label('Void')
                ->icon('heroicon-o-no-symbol')
                ->color('danger')
                ->visible(fn () => ! $this->record->isVoid() && Workflow::canApprove())
                ->requiresConfirmation()
                ->modalDescription('Voiding reverses the receipt in the ledger and releases its invoice allocations (e.g. a bounced cheque or reversed M-Pesa payment).')
                ->form([Forms\Components\Textarea::make('reason')->required()->maxLength(255)])
                ->action(function (array $data) {
                    if (Workflow::run(fn () => app(PaymentService::class)->void($this->record, $data['reason']), 'Receipt voided')) {
                        $this->record = $this->record->fresh();
                        $this->fillForm();
                    }
                }),

            Actions\Action::make('pdf')
                ->label('PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->url(fn () => route('sales.pdf.receipt', ['receipt' => $this->record]), shouldOpenInNewTab: true),
        ];
    }
}
