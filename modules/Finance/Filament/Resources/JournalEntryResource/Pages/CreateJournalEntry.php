<?php

namespace Modules\Finance\Filament\Resources\JournalEntryResource\Pages;

use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Finance\Exceptions\AccountingException;
use Modules\Finance\Filament\Resources\JournalEntryResource;
use Modules\Finance\Services\JournalService;

class CreateJournalEntry extends CreateRecord
{
    protected static string $resource = JournalEntryResource::class;
    protected static ?string $title = 'New manual journal';
    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(JournalService::class)->postManual(
                Carbon::parse($data['entry_date'])->toDateString(),
                $data['description'],
                array_values($data['lines'] ?? []),
                $data['reference'] ?? null,
                $data['notes'] ?? null,
            );
        } catch (AccountingException $e) {
            Notification::make()->danger()->title('Journal not posted')->body($e->getMessage())->persistent()->send();
            $this->halt();
        }
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return "Journal {$this->record->number} posted";
    }

    protected function getCreateFormAction(): \Filament\Actions\Action
    {
        return parent::getCreateFormAction()->label('Post journal');
    }

    protected function getRedirectUrl(): string
    {
        return JournalEntryResource::getUrl('view', ['record' => $this->record]);
    }
}
