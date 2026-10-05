<?php

namespace Modules\Inventory\Filament\Resources;

use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Filament\Concerns\ChecksModuleAccess;
use Modules\Core\Support\Money;
use Modules\Inventory\Filament\Resources\StockMovementResource\Pages;
use Modules\Inventory\Models\StockMovement;

/** Read-only stock ledger across all products and locations. */
class StockMovementResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = StockMovement::class;

    protected static ?string $navigationIcon = 'heroicon-o-queue-list';

    protected static ?string $navigationGroup = 'Inventory';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Stock movements';

    protected static function module(): string
    {
        return 'inventory';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product', 'location', 'user']))
            ->columns([
                Tables\Columns\TextColumn::make('occurred_at')->label('Date')->dateTime('d M Y H:i')->sortable(),
                Tables\Columns\TextColumn::make('product.name')->label('Product')->searchable()->wrap(),
                Tables\Columns\TextColumn::make('location.name')->label('Location'),
                Tables\Columns\TextColumn::make('type')->badge()->formatStateUsing(fn ($state) => StockMovement::TYPES[$state] ?? $state),
                Tables\Columns\TextColumn::make('reference_number')->label('Document')->searchable(),
                Tables\Columns\TextColumn::make('quantity')->alignEnd()
                    ->formatStateUsing(fn ($state) => ($state > 0 ? '+' : '') . rtrim(rtrim(number_format((float) $state, 3), '0'), '.'))
                    ->color(fn ($state) => $state < 0 ? 'danger' : 'success'),
                Tables\Columns\TextColumn::make('total_cost')->label('Value')->alignEnd()->formatStateUsing(fn ($state) => Money::format($state)),
                Tables\Columns\TextColumn::make('balance_after')->label('Balance')->alignEnd()
                    ->formatStateUsing(fn ($state) => rtrim(rtrim(number_format((float) $state, 3), '0'), '.') ?: '0'),
                Tables\Columns\TextColumn::make('user.name')->label('By')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('type')->options(StockMovement::TYPES),
                Tables\Filters\SelectFilter::make('location_id')->relationship('location', 'name')->label('Location'),
                Tables\Filters\SelectFilter::make('product_id')->relationship('product', 'name')->searchable()->label('Product'),
                Tables\Filters\Filter::make('occurred_at')
                    ->form([
                        \Filament\Forms\Components\DatePicker::make('from'),
                        \Filament\Forms\Components\DatePicker::make('until'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('occurred_at', '>=', $d))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('occurred_at', '<=', $d))),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStockMovements::route('/'),
        ];
    }
}
