<?php

namespace Modules\Purchasing\Filament\Resources\GoodsReceivedResource\Pages;

use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Purchasing\Filament\Concerns\InteractsWithPurchasing;
use Modules\Purchasing\Filament\Resources\GoodsReceivedResource;
use Modules\Purchasing\Models\PurchaseOrder;
use Modules\Purchasing\Services\GoodsReceiptService;

class CreateGoodsReceived extends CreateRecord
{
    use InteractsWithPurchasing;

    protected static string $resource = GoodsReceivedResource::class;

    /** Post the GRN straight after saving ("Save and receive"). */
    public bool $postAfterCreate = false;

    protected function fillForm(): void
    {
        $this->callHook('beforeFill');

        $order = PurchaseOrder::query()->find(request()->query('purchase_order'));

        if ($order && $order->isOpen()) {
            $prefill = app(GoodsReceiptService::class)->fromPurchaseOrder($order);
            $this->form->fill($prefill['data'] + ['lines' => $prefill['lines']]);
        } else {
            $this->form->fill();
        }

        $this->callHook('afterFill');
    }

    protected function getFormActions(): array
    {
        return [
            Action::make('createAndReceive')
                ->label('Save and receive stock')
                ->color('success')
                ->requiresConfirmation()
                ->modalDescription('Stock will be added at the unit costs shown and Goods Received Not Invoiced will be credited. Continue?')
                ->action(function () {
                    $this->postAfterCreate = true;
                    $this->create();
                }),
            $this->getCreateFormAction()->label('Save draft')->color('gray'),
            $this->getCancelFormAction(),
        ];
    }

    protected function handleRecordCreation(array $data): Model
    {
        $lines = $data['lines'] ?? [];
        unset($data['lines']);

        return $this->attempt(fn () => app(GoodsReceiptService::class)->save($data, $lines), halt: true);
    }

    protected function afterCreate(): void
    {
        if ($this->postAfterCreate) {
            $this->attempt(fn () => app(GoodsReceiptService::class)->receive($this->getRecord()), 'Goods received and stock updated');
        }
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return $this->postAfterCreate ? null : 'Goods received note saved as draft';
    }
}
