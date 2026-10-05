<?php

namespace Modules\Purchasing\Filament\Resources\GoodsReceivedResource\Pages;

use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Pages\ViewRecord;
use Modules\Purchasing\Filament\Concerns\InteractsWithPurchasing;
use Modules\Purchasing\Filament\Resources\BillResource;
use Modules\Purchasing\Filament\Resources\GoodsReceivedResource;
use Modules\Purchasing\Models\GoodsReceived;
use Modules\Purchasing\Services\GoodsReceiptService;

class ViewGoodsReceived extends ViewRecord
{
    use InteractsWithPurchasing;

    protected static string $resource = GoodsReceivedResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return GoodsReceivedResource::fillData($this->getRecord(), $data);
    }

    protected function grn(): GoodsReceived
    {
        /** @var GoodsReceived */
        return $this->getRecord();
    }

    protected function canManage(): bool
    {
        return (bool) auth()->user()?->can('purchasing.manage');
    }

    protected function refreshRecord(): void
    {
        $this->record = $this->grn()->fresh();
        $this->fillForm();
    }

    public function getSubheading(): ?string
    {
        $grn = $this->grn();

        return $grn->statusLabel() . ' · ' . (GoodsReceived::BILLING_STATUSES[$grn->billing_status] ?? $grn->billing_status)
            . ($grn->journalEntry ? ' · Journal ' . $grn->journalEntry->number : '');
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\EditAction::make()->visible(fn () => $this->grn()->isDraft() && $this->canManage()),

            Actions\Action::make('receive')
                ->label('Receive stock')->icon('heroicon-o-archive-box-arrow-down')->color('success')
                ->requiresConfirmation()
                ->modalDescription('Add the stock to inventory and credit Goods Received Not Invoiced?')
                ->visible(fn () => $this->grn()->isDraft() && $this->canManage())
                ->action(function () {
                    $this->attempt(fn () => app(GoodsReceiptService::class)->receive($this->grn()), 'Goods received and stock updated');
                    $this->refreshRecord();
                }),

            Actions\Action::make('bill')
                ->label('Bill this GRN')->icon('heroicon-o-document-currency-dollar')->color('warning')
                ->visible(fn () => $this->grn()->isPosted() && $this->grn()->billing_status !== GoodsReceived::BILLING_BILLED && $this->canManage())
                ->url(fn () => BillResource::getUrl('create', ['goods_received' => $this->grn()->id])),

            Actions\Action::make('void')
                ->label('Void')->icon('heroicon-o-no-symbol')->color('danger')
                ->form([Forms\Components\TextInput::make('reason')->label('Reason')->required()->maxLength(255)])
                ->modalDescription('Voiding removes the stock again and reverses the GRNI entry. Billed receipts cannot be voided.')
                ->visible(fn () => $this->grn()->status !== GoodsReceived::STATUS_VOID && $this->canManage())
                ->action(function (array $data) {
                    $this->attempt(fn () => app(GoodsReceiptService::class)->void($this->grn(), $data['reason']), 'Goods received note voided');
                    $this->refreshRecord();
                }),
        ];
    }
}
