<?php

namespace Modules\Finance\Filament\Resources\AccountResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Modules\Finance\Filament\Resources\AccountResource;

class EditAccount extends EditRecord
{
    protected static string $resource = AccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('ledger')->label('Ledger')->icon('heroicon-o-book-open')
                ->url(fn () => AccountResource::getUrl('ledger', ['record' => $this->record]))
                ->visible(fn () => $this->record->is_postable),
            Actions\DeleteAction::make()->visible(fn () => $this->record->canBeDeleted()),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $account = $this->record;

        // System accounts: only the name, parent, description and active flag are editable.
        if ($account->is_system) {
            unset($data['code'], $data['type'], $data['subtype'], $data['is_postable'], $data['is_cash_account']);
        } elseif ($account->lines()->exists()) {
            unset($data['type'], $data['subtype'], $data['is_postable']);
        } elseif (isset($data['type'])) {
            $data['normal_balance'] = in_array($data['type'], ['asset', 'expense'], true) ? 'debit' : 'credit';
        }

        unset($data['system_key'], $data['is_system']);

        return $data;
    }
}
