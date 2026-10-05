<?php

namespace Modules\Finance\Filament\Pages;

/**
 * Ledger-based aged payables: supplier sub-ledger lines on Accounts Payable aged by journal date.
 */
class AgedPayables extends AgedReceivables
{
    protected static ?string $navigationIcon = 'heroicon-o-truck';
    protected static ?string $navigationLabel = 'Aged payables';
    protected static ?int $navigationSort = 46;
    protected static ?string $title = 'Aged payables';

    protected function kind(): string
    {
        return 'payable';
    }
}
