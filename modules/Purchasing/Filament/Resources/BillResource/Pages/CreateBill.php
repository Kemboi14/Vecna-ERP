<?php

namespace Modules\Purchasing\Filament\Resources\BillResource\Pages;

use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Purchasing\Filament\Concerns\InteractsWithPurchasing;
use Modules\Purchasing\Filament\Resources\BillResource;
use Modules\Purchasing\Models\GoodsReceived;
use Modules\Purchasing\Models\PurchaseOrder;
use Modules\Purchasing\Services\BillService;

class CreateBill extends CreateRecord
{
    use InteractsWithPurchasing;

    protected static string $resource = BillResource::class;

    public bool $postAfterCreate = false;

    protected function fillForm(): void
    {
        $this->callHook('beforeFill');

        $service = app(BillService::class);
        $prefill = null;

        if ($grn = GoodsReceived::query()->find(request()->query('goods_received'))) {
            $prefill = $this->attempt(fn () => $service->fromGoodsReceived($grn));
        } elseif ($order = PurchaseOrder::query()->find(request()->query('purchase_order'))) {
            $prefill = $service->fromPurchaseOrder($order);
        }

        is_array($prefill)
            ? $this->form->fill($prefill['data'] + ['lines' => $prefill['lines'] ?: [[]]])
            : $this->form->fill();

        $this->callHook('afterFill');
    }

    protected function getFormActions(): array
    {
        return [
            Action::make('createAndPost')
                ->label('Save and post')
                ->color('success')
                ->requiresConfirmation()
                ->modalDescription('Posting records the bill in Accounts Payable and the VAT register. Posted bills cannot be edited, only voided.')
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

        return $this->attempt(fn () => app(BillService::class)->save($data, $lines), halt: true);
    }

    protected function afterCreate(): void
    {
        if ($this->postAfterCreate) {
            $this->attempt(fn () => app(BillService::class)->post($this->getRecord()), 'Bill posted to Accounts Payable');
        }
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return $this->postAfterCreate ? null : 'Bill saved as draft';
    }
}
