<?php

namespace Modules\Purchasing\Filament\Resources\BillPaymentResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\CRM\Models\Supplier;
use Modules\Purchasing\Filament\Concerns\InteractsWithPurchasing;
use Modules\Purchasing\Filament\Resources\BillPaymentResource;
use Modules\Purchasing\Services\SupplierPaymentService;

class CreateBillPayment extends CreateRecord
{
    use InteractsWithPurchasing;

    protected static string $resource = BillPaymentResource::class;

    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        $allocations = [];

        foreach ($data['allocations'] ?? [] as $row) {
            if (filled($row['bill_id'] ?? null)) {
                $allocations[(int) $row['bill_id']] = ($allocations[(int) $row['bill_id']] ?? 0) + (float) $row['amount'];
            }
        }

        return $this->attempt(fn () => app(SupplierPaymentService::class)->pay(
            Supplier::query()->findOrFail($data['supplier_id']),
            (float) $data['amount'],
            $data['method'],
            $data['payment_date'],
            $allocations,
            ($data['account_id'] ?? null) ? (int) $data['account_id'] : null,
            $data['reference'] ?? null,
            $data['notes'] ?? null,
        ), halt: true);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Supplier payment posted';
    }
}
