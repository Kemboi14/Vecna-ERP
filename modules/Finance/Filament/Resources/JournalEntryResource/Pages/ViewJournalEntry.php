<?php

namespace Modules\Finance\Filament\Resources\JournalEntryResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;
use Modules\Finance\Filament\Resources\JournalEntryResource;

class ViewJournalEntry extends ViewRecord
{
    protected static string $resource = JournalEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('reverse')->icon('heroicon-o-arrow-uturn-left')->color('danger')
                ->visible(fn () => JournalEntryResource::canReverse($this->record))
                ->requiresConfirmation()
                ->modalDescription('A reversing entry with debits and credits swapped will be posted. The original stays in the ledger.')
                ->form(JournalEntryResource::reverseForm())
                ->action(function (array $data) {
                    if ($reversal = JournalEntryResource::reverse($this->record, $data)) {
                        $this->redirect(JournalEntryResource::getUrl('view', ['record' => $reversal]));
                    }
                }),
        ];
    }
}
