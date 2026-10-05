<?php

namespace Modules\Purchasing\Filament\Resources\PurchaseOrderResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Purchasing\Filament\Concerns\InteractsWithPurchasing;
use Modules\Purchasing\Filament\Resources\PurchaseOrderResource;
use Modules\Purchasing\Services\PurchaseOrderService;

class CreatePurchaseOrder extends CreateRecord
{
    use InteractsWithPurchasing;

    protected static string $resource = PurchaseOrderResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $lines = $data['lines'] ?? [];
        unset($data['lines']);

        return $this->attempt(fn () => app(PurchaseOrderService::class)->save($data, $lines), halt: true);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Purchase order saved as draft';
    }
}
