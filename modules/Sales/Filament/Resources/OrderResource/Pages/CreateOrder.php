<?php

namespace Modules\Sales\Filament\Resources\OrderResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Modules\Sales\Filament\Resources\OrderResource;
use Modules\Sales\Filament\Support\Workflow;
use Modules\Sales\Services\OrderService;

class CreateOrder extends CreateRecord
{
    protected static string $resource = OrderResource::class;

    protected static ?string $title = 'New sales order';

    protected function handleRecordCreation(array $data): Model
    {
        $order = Workflow::run(
            fn () => app(OrderService::class)->create(Arr::except($data, ['lines']), array_values($data['lines'] ?? [])),
            'Sales order saved',
        );

        if (! $order) {
            $this->halt();
        }

        return $order;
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
