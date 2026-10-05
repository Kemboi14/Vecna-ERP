<?php

namespace Modules\Inventory\Filament\Resources\ProductResource\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Modules\Core\Support\Money;
use Modules\Inventory\Models\StockMovement;

/** Stock card: every movement of this product with running balance per location. */
class MovementsRelationManager extends RelationManager
{
    protected static string $relationship = 'movements';

    protected static ?string $title = 'Stock card';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('occurred_at')->label('Date')->dateTime('d M Y H:i')->sortable(),
                Tables\Columns\TextColumn::make('type')->badge()->formatStateUsing(fn ($state) => StockMovement::TYPES[$state] ?? $state),
                Tables\Columns\TextColumn::make('reference_number')->label('Document')->searchable(),
                Tables\Columns\TextColumn::make('location.name')->label('Location'),
                Tables\Columns\TextColumn::make('quantity')->alignEnd()
                    ->formatStateUsing(fn ($state) => ($state > 0 ? '+' : '') . rtrim(rtrim(number_format((float) $state, 3), '0'), '.'))
                    ->color(fn ($state) => $state < 0 ? 'danger' : 'success'),
                Tables\Columns\TextColumn::make('balance_after')->label('Balance')->alignEnd()
                    ->formatStateUsing(fn ($state) => rtrim(rtrim(number_format((float) $state, 3), '0'), '.') ?: '0'),
                Tables\Columns\TextColumn::make('unit_cost')->label('Unit cost')->alignEnd()->formatStateUsing(fn ($state) => Money::format($state)),
                Tables\Columns\TextColumn::make('user.name')->label('By')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('type')->options(StockMovement::TYPES),
                Tables\Filters\SelectFilter::make('location_id')->relationship('location', 'name')->label('Location'),
            ]);
    }
}
