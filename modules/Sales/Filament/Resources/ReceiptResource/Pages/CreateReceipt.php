<?php

namespace Modules\Sales\Filament\Resources\ReceiptResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\CRM\Models\Customer;
use Modules\Sales\Filament\Resources\ReceiptResource;
use Modules\Sales\Filament\Support\Workflow;
use Modules\Sales\Services\PaymentService;

class CreateReceipt extends CreateRecord
{
    protected static string $resource = ReceiptResource::class;

    protected static ?string $title = 'Record customer payment';

    protected function handleRecordCreation(array $data): Model
    {
        $allocations = [];

        foreach ($data['allocations'] ?? [] as $row) {
            if (filled($row['invoice_id'] ?? null)) {
                $allocations[(int) $row['invoice_id']] = (float) $row['amount'];
            }
        }

        $receipt = Workflow::run(fn () => app(PaymentService::class)->receive(
            Customer::query()->findOrFail($data['customer_id']),
            (float) $data['amount'],
            $data['method'],
            $data['receipt_date'],
            $data['reference'] ?? null,
            $allocations,
            filled($data['account_id'] ?? null) ? (int) $data['account_id'] : null,
            null,
            $data['notes'] ?? null,
        ), 'Payment recorded');

        if (! $receipt) {
            $this->halt();
        }

        return $receipt;
    }

    protected function getCreatedNotification(): ?\Filament\Notifications\Notification
    {
        return null;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
