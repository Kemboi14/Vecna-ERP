<?php

namespace Modules\Purchasing\Filament\Resources\BillResource\Pages;

use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Pages\ViewRecord;
use Modules\Core\Support\Money;
use Modules\Finance\Models\Account;
use Modules\Purchasing\Filament\Concerns\InteractsWithPurchasing;
use Modules\Purchasing\Filament\Resources\BillPaymentResource;
use Modules\Purchasing\Filament\Resources\BillResource;
use Modules\Purchasing\Models\Bill;
use Modules\Purchasing\Services\BillService;
use Modules\Purchasing\Services\SupplierPaymentService;

class ViewBill extends ViewRecord
{
    use InteractsWithPurchasing;

    protected static string $resource = BillResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return BillResource::fillData($this->getRecord(), $data);
    }

    protected function bill(): Bill
    {
        /** @var Bill */
        return $this->getRecord();
    }

    protected function canManage(): bool
    {
        return (bool) auth()->user()?->can('purchasing.manage');
    }

    protected function refreshRecord(): void
    {
        $this->record = $this->bill()->fresh();
        $this->fillForm();
    }

    public function getSubheading(): ?string
    {
        $bill = $this->bill();

        return $bill->statusLabel()
            . ' · Payable ' . Money::format($bill->amount_payable)
            . ' · Paid ' . Money::format($bill->amount_paid)
            . ' · Balance ' . Money::format($bill->balance_due)
            . ($bill->isOverdue() ? ' · OVERDUE' : '');
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\EditAction::make()->visible(fn () => $this->bill()->isDraft() && $this->canManage()),

            Actions\Action::make('post')
                ->label('Post bill')->icon('heroicon-o-check-circle')->color('success')
                ->requiresConfirmation()
                ->modalDescription('Record this bill in Accounts Payable and the VAT register? Posted bills cannot be edited, only voided.')
                ->visible(fn () => $this->bill()->isDraft() && $this->canManage())
                ->action(function () {
                    $this->attempt(fn () => app(BillService::class)->post($this->bill()), 'Bill posted to Accounts Payable');
                    $this->refreshRecord();
                }),

            Actions\Action::make('pay')
                ->label('Pay')->icon('heroicon-o-banknotes')->color('primary')
                ->visible(fn () => $this->bill()->isOpen() && $this->canManage())
                ->fillForm(fn () => [
                    'amount' => (float) $this->bill()->balance_due,
                    'payment_date' => today()->toDateString(),
                    'method' => 'bank',
                ])
                ->form([
                    Forms\Components\TextInput::make('amount')->numeric()->minValue(0.01)->required()->prefix('KES')
                        ->maxValue(fn () => (float) $this->bill()->balance_due),
                    Forms\Components\DatePicker::make('payment_date')->required()->native(false)->displayFormat('d M Y'),
                    Forms\Components\Select::make('method')->options(collect(config('vecna.payment_methods'))->map(fn ($m) => $m['label']))->required(),
                    Forms\Components\Select::make('account_id')->label('Pay from account')
                        ->helperText('Leave empty to use the default account for the method.')
                        ->options(fn () => Account::query()->cashAccounts()->orderBy('code')->pluck('name', 'id')),
                    Forms\Components\TextInput::make('reference')->label('Reference (M-Pesa code, cheque no.)')->maxLength(100),
                ])
                ->action(function (array $data) {
                    $bill = $this->bill();
                    $payment = $this->attempt(fn () => app(SupplierPaymentService::class)->pay(
                        $bill->supplier, (float) $data['amount'], $data['method'], $data['payment_date'],
                        [$bill->id => (float) $data['amount']], ($data['account_id'] ?? null) ? (int) $data['account_id'] : null, $data['reference'] ?? null,
                    ), 'Payment recorded');
                    $this->refreshRecord();

                    if ($payment) {
                        $this->redirect(BillPaymentResource::getUrl('view', ['record' => $payment]));
                    }
                }),

            Actions\Action::make('void')
                ->label('Void')->icon('heroicon-o-no-symbol')->color('danger')
                ->form([Forms\Components\TextInput::make('reason')->label('Reason')->required()->maxLength(255)])
                ->modalDescription('Voiding reverses the ledger entry, the input VAT and any stock received on this bill. Bills with payments cannot be voided.')
                ->visible(fn () => $this->bill()->status !== Bill::STATUS_VOID && $this->canManage())
                ->action(function (array $data) {
                    $this->attempt(fn () => app(BillService::class)->void($this->bill(), $data['reason']), 'Bill voided');
                    $this->refreshRecord();
                }),
        ];
    }
}
