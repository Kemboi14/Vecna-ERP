<?php

namespace Modules\Inventory\Filament\Resources\ProductResource\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Modules\Core\Support\Money;

/**
 * Read-only quantities per location. Stock changes only through adjustments,
 * transfers, receipts and sales.
 */
class StocksRelationManager extends RelationManager
{
    protected static string $relationship = 'stocks';

    protected static ?string $title = 'Stock by location';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('location.name')->label('Location'),
                Tables\Columns\TextColumn::make('quantity')->alignEnd()
                    ->formatStateUsing(fn ($state) => rtrim(rtrim(number_format((float) $state, 3), '0'), '.') ?: '0'),
                Tables\Columns\TextColumn::make('value')->label('Value at cost')->alignEnd()
                    ->state(fn ($record) => Money::format((float) $record->quantity * (float) $this->getOwnerRecord()->cost_price)),
                Tables\Columns\TextColumn::make('updated_at')->label('Last movement')->since(),
            ])
            ->paginated(false);
    }
}
