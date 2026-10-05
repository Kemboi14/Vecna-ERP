<?php

namespace Modules\Sales\Filament\Resources\InvoiceResource\Pages;

use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Pages\ViewRecord;
use Modules\Core\Support\Money;
use Modules\Finance\Models\Account;
use Modules\Inventory\Models\Location;
use Modules\Sales\Filament\Resources\CreditNoteResource;
use Modules\Sales\Filament\Resources\InvoiceResource;
use Modules\Sales\Filament\Resources\ReceiptResource;
use Modules\Sales\Filament\Support\Workflow;
use Modules\Sales\Models\CreditNote;
use Modules\Sales\Models\Invoice;
use Modules\Sales\Models\InvoiceItem;
use Modules\Sales\Services\CreditNoteService;
use Modules\Sales\Services\InvoiceService;
use Modules\Sales\Services\PaymentService;

/**
 * @property Invoice $record
 */
class ViewInvoice extends ViewRecord
{
    protected static string $resource = InvoiceResource::class;

    public function getTitle(): string
    {
        return 'Invoice ' . $this->record->displayNumber();
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\EditAction::make()->visible(fn () => InvoiceResource::canEdit($this->record)),

            Actions\Action::make('issue')
                ->label('Issue invoice')
                ->icon('heroicon-o-paper-airplane')
                ->color('success')
                ->visible(fn () => $this->record->isDraft() && Workflow::canManage())
                ->requiresConfirmation()
                ->modalHeading('Issue this invoice?')
                ->modalDescription(fn () => sprintf(
                    'This assigns the invoice number, issues stock and posts %s to %s\'s account. Issued invoices cannot be edited.',
                    Money::format($this->record->total), $this->record->customer?->name,
                ))
                ->action(function () {
                    $invoice = Workflow::run(fn () => app(InvoiceService::class)->issue($this->record), 'Invoice issued');
                    $invoice && $this->refreshRecord();
                }),

            Actions\Action::make('recordPayment')
                ->label('Record payment')
                ->icon('heroicon-o-banknotes')
                ->color('primary')
                ->visible(fn () => $this->record->isOpen() && Workflow::canManage())
                ->fillForm(fn () => [
                    'amount' => (float) $this->record->balance_due,
                    'method' => 'mpesa',
                    'receipt_date' => today()->toDateString(),
                ])
                ->form([
                    Forms\Components\TextInput::make('amount')->numeric()->required()->minValue(0.01)->prefix('KES')
                        ->helperText(fn () => 'Outstanding: ' . Money::format($this->record->balance_due) . '. Any excess is kept as customer credit.'),
                    Forms\Components\Select::make('method')->options(collect(config('vecna.payment_methods'))->map(fn ($m) => $m['label']))->required(),
                    Forms\Components\Select::make('account_id')->label('Deposit to')
                        ->options(fn () => Account::query()->cashAccounts()->active()->orderBy('code')->pluck('name', 'id'))
                        ->placeholder('Default account for the method'),
                    Forms\Components\DatePicker::make('receipt_date')->label('Date received')->required()->maxDate(today())->native(false)->displayFormat('d M Y'),
                    Forms\Components\TextInput::make('reference')->label('Reference (M-Pesa code, cheque no.)')->maxLength(100),
                    Forms\Components\Textarea::make('notes')->rows(2),
                ])
                ->action(function (array $data) {
                    $amount = (float) $data['amount'];
                    $receipt = Workflow::run(fn () => app(PaymentService::class)->receive(
                        $this->record->customer, $amount, $data['method'], $data['receipt_date'], $data['reference'] ?? null,
                        [$this->record->id => min($amount, (float) $this->record->balance_due)],
                        filled($data['account_id'] ?? null) ? (int) $data['account_id'] : null, null, $data['notes'] ?? null,
                    ), 'Payment recorded');
                    $receipt && $this->refreshRecord();
                }),

            Actions\Action::make('creditNote')
                ->label('Credit note')
                ->icon('heroicon-o-receipt-refund')
                ->color('warning')
                ->visible(fn () => $this->record->isPosted() && $this->record->uncreditedAmount() > 0 && Workflow::canManage())
                ->modalWidth('4xl')
                ->fillForm(fn () => [
                    'credit_date' => today()->toDateString(),
                    'reason' => 'goods_returned',
                    'restock_location_id' => $this->record->location_id,
                    'lines' => $this->record->items->filter(fn (InvoiceItem $i) => $i->remainingQuantity() > 0)->map(fn (InvoiceItem $i) => [
                        'invoice_item_id' => $i->id,
                        'description' => $i->description,
                        'remaining' => $i->remainingQuantity(),
                        'quantity' => 0,
                        'restock' => $i->isStockLine(),
                    ])->values()->all(),
                ])
                ->form([
                    Forms\Components\Grid::make(3)->schema([
                        Forms\Components\DatePicker::make('credit_date')->label('Date')->required()->native(false)->displayFormat('d M Y'),
                        Forms\Components\Select::make('reason')->options(CreditNote::REASONS)->required(),
                        Forms\Components\Select::make('restock_location_id')->label('Return goods to')
                            ->options(fn () => Location::query()->active()->pluck('name', 'id'))
                            ->placeholder('Do not restock'),
                    ]),
                    Forms\Components\Repeater::make('lines')
                        ->label('Quantities to credit')
                        ->schema([
                            Forms\Components\Hidden::make('invoice_item_id'),
                            Forms\Components\TextInput::make('description')->disabled()->dehydrated(false)->columnSpan(3),
                            Forms\Components\TextInput::make('remaining')->label('Can credit')->disabled()->dehydrated(false),
                            Forms\Components\TextInput::make('quantity')->label('Credit qty')->numeric()->minValue(0)->required(),
                            Forms\Components\Toggle::make('restock')->label('Restock')->inline(false),
                        ])
                        ->columns(6)
                        ->addable(false)
                        ->reorderable(false)
                        ->helperText('Enter the quantity to credit on each line (0 to skip). Leave all at 0 and tick "Credit everything" to credit the full remaining invoice.'),
                    Forms\Components\Toggle::make('credit_all')->label('Credit everything not yet credited'),
                    Forms\Components\Textarea::make('notes')->rows(2),
                ])
                ->action(function (array $data) {
                    $lines = ($data['credit_all'] ?? false) ? [] : collect($data['lines'] ?? [])
                        ->filter(fn ($l) => (float) ($l['quantity'] ?? 0) > 0)
                        ->map(fn ($l) => ['invoice_item_id' => (int) $l['invoice_item_id'], 'quantity' => (float) $l['quantity'], 'restock' => (bool) ($l['restock'] ?? false)])
                        ->values()->all();

                    if (! ($data['credit_all'] ?? false) && $lines === []) {
                        \Filament\Notifications\Notification::make()->danger()
                            ->title('Enter a quantity on at least one line, or choose "Credit everything".')->send();

                        return;
                    }

                    $note = Workflow::run(fn () => app(CreditNoteService::class)->create(
                        $this->record, $data['reason'], $lines, $data['credit_date'],
                        filled($data['restock_location_id'] ?? null) ? (int) $data['restock_location_id'] : null, $data['notes'] ?? null,
                    ), 'Credit note issued');

                    if ($note) {
                        $this->redirect(CreditNoteResource::getUrl('view', ['record' => $note]));
                    }
                }),

            Actions\Action::make('void')
                ->label('Void')
                ->icon('heroicon-o-no-symbol')
                ->color('danger')
                ->visible(fn () => $this->record->isPosted() && (float) $this->record->amount_paid == 0.0
                    && (float) $this->record->amount_credited == 0.0 && Workflow::canApprove())
                ->requiresConfirmation()
                ->modalDescription('Voiding reverses the ledger entry, output VAT and stock movements. The number is kept and marked void.')
                ->form([Forms\Components\Textarea::make('reason')->required()->maxLength(255)])
                ->action(function (array $data) {
                    $invoice = Workflow::run(fn () => app(InvoiceService::class)->void($this->record, $data['reason']), 'Invoice voided');
                    $invoice && $this->refreshRecord();
                }),

            Actions\ActionGroup::make([
                Actions\Action::make('pdf')
                    ->label('Download PDF')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->url(fn () => route('sales.pdf.invoice', ['invoice' => $this->record, 'download' => 1])),
                Actions\Action::make('print')
                    ->label('Open PDF')
                    ->icon('heroicon-o-printer')
                    ->url(fn () => route('sales.pdf.invoice', ['invoice' => $this->record]), shouldOpenInNewTab: true),
                Actions\Action::make('statement')
                    ->label('Customer statement')
                    ->icon('heroicon-o-document-chart-bar')
                    ->url(fn () => route('sales.pdf.statement', ['customer' => $this->record->customer_id]), shouldOpenInNewTab: true),
                Actions\Action::make('payments')
                    ->label('Customer payments')
                    ->icon('heroicon-o-banknotes')
                    ->url(fn () => ReceiptResource::getUrl('index')),
            ])->label('More')->icon('heroicon-m-ellipsis-vertical')->button()->color('gray'),
        ];
    }

    protected function refreshRecord(): void
    {
        $this->record = $this->record->fresh();
        $this->fillForm();
    }
}
