<?php

namespace Modules\Sales\Filament\Resources\QuotationResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Modules\Sales\Filament\Resources\QuotationResource;
use Modules\Sales\Filament\Support\Workflow;
use Modules\Sales\Services\QuotationService;

class CreateQuotation extends CreateRecord
{
    protected static string $resource = QuotationResource::class;

    protected static ?string $title = 'New quotation';

    protected function handleRecordCreation(array $data): Model
    {
        $quotation = Workflow::run(
            fn () => app(QuotationService::class)->create(Arr::except($data, ['lines']), array_values($data['lines'] ?? [])),
            'Quotation saved',
        );

        if (! $quotation) {
            $this->halt();
        }

        return $quotation;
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
