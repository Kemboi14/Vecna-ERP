<?php

namespace Modules\Inventory\Filament\Widgets;

use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Modules\Core\Support\Plan;
use Modules\Inventory\Filament\Resources\ProductResource;
use Modules\Inventory\Models\Product;

class LowStockAlertsWidget extends TableWidget
{
    protected static ?string $heading = 'Products to reorder';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 20;

    public static function canView(): bool
    {
        return Plan::allows('inventory') && (bool) auth()->user()?->can('inventory.view');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Product::query()->active()->lowStock()->with('unit')->withSum('stocks as on_hand', 'quantity'))
            ->columns([
                Tables\Columns\TextColumn::make('sku')->label('SKU'),
                Tables\Columns\TextColumn::make('name'),
                Tables\Columns\TextColumn::make('on_hand')->label('On hand')->alignEnd()->color('danger')
                    ->formatStateUsing(fn ($state, Product $record) => rtrim(rtrim(number_format((float) $state, 3), '0'), '.') . ' ' . $record->unit?->short_name),
                Tables\Columns\TextColumn::make('reorder_level')->label('Reorder at')->alignEnd()
                    ->formatStateUsing(fn ($state) => rtrim(rtrim(number_format((float) $state, 3), '0'), '.')),
                Tables\Columns\TextColumn::make('reorder_quantity')->label('Suggested order')->alignEnd()
                    ->formatStateUsing(fn ($state, Product $record) => rtrim(rtrim(number_format(max((float) $state, (float) $record->reorder_level - (float) $record->on_hand), 3), '0'), '.')),
            ])
            ->recordUrl(fn (Product $record) => ProductResource::getUrl('edit', ['record' => $record]))
            ->paginated([5, 10, 25])
            ->emptyStateHeading('All products are above their reorder levels');
    }
}
