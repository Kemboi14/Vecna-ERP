<?php

namespace Modules\POS\Filament\Widgets;

use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Modules\POS\Models\SaleItem;
use Illuminate\Support\Facades\DB;

class BestSellingProductsWidget extends BaseWidget
{
    protected static ?int $sort = 3;
    protected int | string | array $columnSpan = 'full';
    protected static ?string $heading = 'Best Selling Products Today';

    public function getTableRecordKey($record): string
    {
        return (string) $record->product_id;
    }

    public function table(Table $table): Table
    {
        try {
            $query = SaleItem::select(
                    'product_id',
                    DB::raw('SUM(quantity) as total_quantity'),
                    DB::raw('SUM(subtotal) as total_revenue')
                )
                ->whereHas('sale', function ($query) {
                    $query->whereDate('created_at', today());
                })
                ->with('product')
                ->groupBy('product_id')
                ->orderByDesc('total_quantity')
                ->limit(10);
        } catch (\Exception $e) {
            $query = SaleItem::query()->whereRaw('1 = 0');
        }

        return $table
            ->query($query)
            ->columns([
                Tables\Columns\TextColumn::make('product.name')
                    ->label('Product')
                    ->searchable()
                    ->icon('heroicon-o-cube'),

                Tables\Columns\TextColumn::make('product.sku')
                    ->label('SKU')
                    ->searchable(),

                Tables\Columns\TextColumn::make('total_quantity')
                    ->label('Qty Sold')
                    ->alignCenter()
                    ->badge()
                    ->color('success'),

                Tables\Columns\TextColumn::make('total_revenue')
                    ->label('Revenue')
                    ->money('KES')
                    ->sortable()
                    ->weight('bold')
                    ->color('success'),

                Tables\Columns\TextColumn::make('product.selling_price')
                    ->label('Unit Price')
                    ->money('KES'),
            ]);
    }
}
