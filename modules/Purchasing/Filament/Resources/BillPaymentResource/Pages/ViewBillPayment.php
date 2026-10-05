<?php

namespace Modules\Purchasing\Filament\Resources\BillPaymentResource\Pages;

use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Pages\ViewRecord;
use Modules\Core\Support\Money;
use Modules\Purchasing\Filament\Concerns\InteractsWithPurchasing;
use Modules\Purchasing\Filament\Resources\BillPaymentResource;
use Modules\Purchasing\Models\BillPayment;
use Modules\Purchasing\Services\SupplierPaymentService;

class ViewBillPayment extends ViewRecord
{
    use InteractsWithPurchasing;

    protected static string $resource = BillPaymentResource::class;

    protected function payment(): BillPayment
    {
        /** @var BillPayment */
        return $this->getRecord();
    }

    protected function canManage(): bool
    {
        return (bool) auth()->user()?->can('purchasing.manage');
    }

    public function getSubheading(): ?string
    {
        $payment = $this->payment()->loadMissing('allocations.bill');
        $applied = $payment->allocations->map(fn ($a) => "{$a->bill?->number} " . Money::format($a->amount))->implode(', ');

        return $payment->statusLabel() . ' · Allocated ' . Money::format($payment->allocated_amount)
            . ($applied ? " ({$applied})" : '')
            . ((float) $payment->unallocated_amount > 0 ? ' · On account ' . Money::format($payment->unallocated_amount) : '');
    }

    protected function refreshRecord(): void
    {
        $this->record = $this->payment()->fresh();
        $this->fillForm();
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('remittance')
                ->label('Remittance advice')->icon('heroicon-o-printer')->color('gray')
                ->url(fn () => route('purchasing.payments.remittance', ['id' => $this->payment()->id]), shouldOpenInNewTab: true),

            Actions\Action::make('allocate')
                ->label('Allocate advance')->icon('heroicon-o-arrows-right-left')
                ->requiresConfirmation()
                ->modalDescription('Apply the unallocated amount to this supplier\'s oldest due bills?')
                ->visible(fn () => ! $this->payment()->isVoid() && (float) $this->payment()->unallocated_amount > 0 && $this->canManage())
                ->action(function () {
                    $this->attempt(fn () => app(SupplierPaymentService::class)->allocate($this->payment()), 'Advance allocated to bills');
                    $this->refreshRecord();
                }),

            Actions\Action::make('void')
                ->label('Void')->icon('heroicon-o-no-symbol')->color('danger')
                ->form([Forms\Components\TextInput::make('reason')->label('Reason')->required()->maxLength(255)])
                ->modalDescription('Voiding reverses the payment in the ledger and re-opens the bills it settled.')
                ->visible(fn () => ! $this->payment()->isVoid() && $this->canManage())
                ->action(function (array $data) {
                    $this->attempt(fn () => app(SupplierPaymentService::class)->void($this->payment(), $data['reason']), 'Payment voided');
                    $this->refreshRecord();
                }),
        ];
    }
}
