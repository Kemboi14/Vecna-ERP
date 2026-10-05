<?php

namespace Modules\Sales\Filament\Resources\InvoiceResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Modules\Sales\Filament\Resources\InvoiceResource;
use Modules\Sales\Filament\Support\Workflow;
use Modules\Sales\Services\InvoiceService;

class CreateInvoice extends CreateRecord
{
    protected static string $resource = InvoiceResource::class;

    protected static ?string $title = 'New invoice';

    protected function handleRecordCreation(array $data): Model
    {
        $invoice = Workflow::run(
            fn () => app(InvoiceService::class)->saveDraft(Arr::except($data, ['lines']), array_values($data['lines'] ?? [])),
            'Draft invoice saved',
            'Review it and click "Issue invoice" to post it.',
        );

        if (! $invoice) {
            $this->halt();
        }

        return $invoice;
    }

    protected function getCreatedNotification(): ?\Filament\Notifications\Notification
    {
        return null; // Workflow::run already notified
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
