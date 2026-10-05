<?php

namespace Modules\Finance\Filament\Resources\AccountResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Modules\Finance\Filament\Resources\AccountResource;

class CreateAccount extends CreateRecord
{
    protected static string $resource = AccountResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Custom accounts are never system accounts and carry no system key.
        $data['is_cash_account'] = ($data['type'] ?? null) === 'asset' && ! empty($data['is_cash_account']);
        $data['normal_balance'] = in_array($data['type'], ['asset', 'expense'], true) ? 'debit' : 'credit';

        if (($data['subtype'] ?? null) === 'header') {
            $data['is_postable'] = false;
        }

        return $data;
    }
}
