<?php

namespace Modules\Finance\Filament\Resources;

use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Filament\Concerns\ChecksModuleAccess;
use Modules\Core\Support\Money;
use Modules\Finance\Filament\Pages\VatReturn;
use Modules\Finance\Filament\Resources\VatTransactionResource\Pages;
use Modules\Finance\Models\VatTransaction;
use Modules\Finance\Services\VatCalculationService;

/**
 * Read-only VAT register (written by the document services through VatCalculationService).
 */
class VatTransactionResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = VatTransaction::class;
    protected static ?string $navigationIcon = 'heroicon-o-table-cells';
    protected static ?string $navigationGroup = 'Accounting';
    protected static ?string $navigationLabel = 'VAT register';
    protected static ?string $modelLabel = 'VAT register entry';
    protected static ?string $pluralModelLabel = 'VAT register';
    protected static ?int $navigationSort = 30;

    protected static function module(): string
    {
        return 'finance';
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

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('document_date')->orderByDesc('id'))
            ->columns([
                Tables\Columns\TextColumn::make('period')->sortable(),
                Tables\Columns\TextColumn::make('document_date')->label('Date')->date('d M Y')->sortable(),
                Tables\Columns\TextColumn::make('direction')->badge()
                    ->formatStateUsing(fn ($state) => $state === 'output' ? 'Output (sales)' : 'Input (purchases)')
                    ->color(fn ($state) => $state === 'output' ? 'success' : 'info'),
                Tables\Columns\TextColumn::make('document_number')->label('Document')->searchable(),
                Tables\Columns\TextColumn::make('counterparty_name')->label('Customer / supplier')->searchable()->placeholder('—'),
                Tables\Columns\TextColumn::make('counterparty_pin')->label('KRA PIN')->searchable()->placeholder('—'),
                Tables\Columns\TextColumn::make('tax_category')->label('Category')
                    ->formatStateUsing(fn ($state) => VatCalculationService::categoryOptions()[$state] ?? $state),
                Tables\Columns\TextColumn::make('taxable_amount')->label('Taxable value')->alignEnd()->formatStateUsing(fn ($state) => Money::format($state, null))
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->formatStateUsing(fn ($state) => Money::format($state, null))),
                Tables\Columns\TextColumn::make('vat_amount')->label('VAT')->alignEnd()->formatStateUsing(fn ($state) => Money::format($state, null))
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->formatStateUsing(fn ($state) => Money::format($state, null))),
                Tables\Columns\TextColumn::make('status')->badge()->color(fn ($state) => $state === 'filed' ? 'success' : 'gray'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('period')->options(fn () => VatReturn::periodOptions())
                    ->default(today()->format('Y-m')),
                Tables\Filters\SelectFilter::make('direction')->options(['output' => 'Output (sales)', 'input' => 'Input (purchases)']),
                Tables\Filters\SelectFilter::make('tax_category')->label('Category')->options(VatCalculationService::categoryOptions()),
                Tables\Filters\SelectFilter::make('status')->options(['open' => 'Open', 'filed' => 'Filed']),
            ])
            ->actions([]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListVatTransactions::route('/')];
    }
}
