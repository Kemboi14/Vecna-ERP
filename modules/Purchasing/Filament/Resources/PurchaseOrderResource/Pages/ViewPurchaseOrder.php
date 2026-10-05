<?php

namespace Modules\Purchasing\Filament\Resources\PurchaseOrderResource\Pages;

use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Pages\ViewRecord;
use Modules\Purchasing\Filament\Concerns\InteractsWithPurchasing;
use Modules\Purchasing\Filament\Resources\BillResource;
use Modules\Purchasing\Filament\Resources\GoodsReceivedResource;
use Modules\Purchasing\Filament\Resources\PurchaseOrderResource;
use Modules\Purchasing\Models\PurchaseOrder;
use Modules\Purchasing\Services\PurchaseOrderService;

class ViewPurchaseOrder extends ViewRecord
{
    use InteractsWithPurchasing;

    protected static string $resource = PurchaseOrderResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return PurchaseOrderResource::fillData($this->getRecord(), $data);
    }

    protected function order(): PurchaseOrder
    {
        /** @var PurchaseOrder */
        return $this->getRecord();
    }

    protected function canManage(): bool
    {
        return (bool) auth()->user()?->can('purchasing.manage');
    }

    protected function afterAction(): void
    {
        $this->record = $this->order()->fresh();
        $this->fillForm();
    }

    public function getSubheading(): ?string
    {
        $order = $this->order();

        return $order->statusLabel() . ' · ' . (PurchaseOrder::BILLING_STATUSES[$order->billing_status] ?? $order->billing_status);
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\EditAction::make()->visible(fn () => $this->order()->isDraft() && $this->canManage()),

            Actions\Action::make('approve')
                ->label('Approve')->icon('heroicon-o-check-badge')->color('success')
                ->requiresConfirmation()
                ->modalDescription('Approve this purchase order? It can then be sent to the supplier and received against.')
                ->visible(fn () => $this->order()->isDraft() && $this->canManage())
                ->action(function () {
                    $this->attempt(fn () => app(PurchaseOrderService::class)->approve($this->order()), 'Purchase order approved');
                    $this->afterAction();
                }),

            Actions\Action::make('send')
                ->label('Mark as sent')->icon('heroicon-o-paper-airplane')
                ->requiresConfirmation()
                ->visible(fn () => $this->order()->status === PurchaseOrder::STATUS_APPROVED && $this->canManage())
                ->action(function () {
                    $this->attempt(fn () => app(PurchaseOrderService::class)->send($this->order()), 'Purchase order marked as sent');
                    $this->afterAction();
                }),

            Actions\Action::make('receive')
                ->label('Receive goods from this PO')->icon('heroicon-o-truck')->color('primary')
                ->visible(fn () => $this->order()->isOpen() && $this->order()->hasOutstandingReceipts() && $this->canManage())
                ->url(fn () => GoodsReceivedResource::getUrl('create', ['purchase_order' => $this->order()->id])),

            Actions\Action::make('bill')
                ->label('Bill this PO')->icon('heroicon-o-document-currency-dollar')->color('warning')
                ->visible(fn () => $this->order()->isOpen() && $this->order()->billing_status !== PurchaseOrder::BILLING_BILLED && $this->canManage())
                ->url(fn () => BillResource::getUrl('create', ['purchase_order' => $this->order()->id])),

            Actions\Action::make('pdf')
                ->label('PDF')->icon('heroicon-o-printer')->color('gray')
                ->url(fn () => route('purchasing.purchase-orders.pdf', ['id' => $this->order()->id]), shouldOpenInNewTab: true),

            Actions\ActionGroup::make([
                Actions\Action::make('close')
                    ->label('Close order')->icon('heroicon-o-lock-closed')
                    ->form([Forms\Components\TextInput::make('reason')->label('Reason')->maxLength(255)])
                    ->modalDescription('Closing stops further receipts; quantities not yet delivered are no longer expected.')
                    ->visible(fn () => $this->order()->isOpen() && $this->canManage())
                    ->action(function (array $data) {
                        $this->attempt(fn () => app(PurchaseOrderService::class)->close($this->order(), $data['reason'] ?? null), 'Purchase order closed');
                        $this->afterAction();
                    }),
                Actions\Action::make('cancel')
                    ->label('Cancel order')->icon('heroicon-o-x-circle')->color('danger')
                    ->form([Forms\Components\TextInput::make('reason')->label('Reason')->required()->maxLength(255)])
                    ->visible(fn () => in_array($this->order()->status, [PurchaseOrder::STATUS_DRAFT, PurchaseOrder::STATUS_APPROVED, PurchaseOrder::STATUS_SENT], true) && $this->canManage())
                    ->action(function (array $data) {
                        $this->attempt(fn () => app(PurchaseOrderService::class)->cancel($this->order(), $data['reason']), 'Purchase order cancelled');
                        $this->afterAction();
                    }),
            ])->label('More')->icon('heroicon-m-ellipsis-vertical')->button()->color('gray'),
        ];
    }
}
