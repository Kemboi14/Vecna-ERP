<?php

namespace Modules\Sales\Filament\Resources;

use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Filament\Concerns\ChecksModuleAccess;
use Modules\Sales\Filament\Resources\CreditNoteResource\Pages;
use Modules\Sales\Filament\Support\DocumentTable;
use Modules\Sales\Models\CreditNote;

/**
 * Credit notes are raised from an invoice ("Credit note" action on the invoice screen).
 */
class CreditNoteResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = CreditNote::class;

    protected static ?string $navigationIcon = 'heroicon-o-receipt-refund';

    protected static ?string $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 40;

    protected static ?string $recordTitleAttribute = 'number';

    protected static function module(): string
    {
        return 'sales';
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
            ->columns([
                Tables\Columns\TextColumn::make('number')->searchable()->sortable()->weight('bold'),
                Tables\Columns\TextColumn::make('invoice.number')->label('Invoice')->searchable(),
                Tables\Columns\TextColumn::make('customer.name')->label('Customer')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('credit_date')->label('Date')->date('d M Y')->sortable(),
                Tables\Columns\TextColumn::make('reason')->formatStateUsing(fn ($state) => CreditNote::REASONS[$state] ?? $state),
                DocumentTable::money('total', 'Total'),
                DocumentTable::status(CreditNote::class),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                DocumentTable::statusFilter(CreditNote::class),
                DocumentTable::dateFilter('credit_date', 'Credit date'),
            ])
            ->actions([Tables\Actions\ViewAction::make()]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make()
                ->schema([
                    Infolists\Components\TextEntry::make('number')->label('Credit note no.')->weight('bold'),
                    DocumentTable::statusEntry(CreditNote::class),
                    Infolists\Components\TextEntry::make('invoice.number')->label('Invoice')
                        ->url(fn (CreditNote $record) => InvoiceResource::getUrl('view', ['record' => $record->invoice_id])),
                    Infolists\Components\TextEntry::make('customer.name')->label('Customer'),
                    Infolists\Components\TextEntry::make('credit_date')->label('Date')->date('d M Y'),
                    Infolists\Components\TextEntry::make('reason')->formatStateUsing(fn ($state) => CreditNote::REASONS[$state] ?? $state),
                    Infolists\Components\TextEntry::make('restockLocation.name')->label('Goods returned to')->placeholder('Not restocked'),
                    Infolists\Components\TextEntry::make('issuer.name')->label('Issued by')->placeholder('-'),
                    Infolists\Components\TextEntry::make('void_reason')->label('Void reason')->visible(fn (CreditNote $record) => $record->isVoid()),
                ])
                ->columns(4),
            Infolists\Components\Section::make('Lines')->schema([DocumentTable::linesEntry()]),
            Infolists\Components\Section::make('Totals')
                ->schema([
                    DocumentTable::moneyEntry('subtotal', 'Subtotal (excl. VAT)'),
                    DocumentTable::moneyEntry('vat_total', 'VAT'),
                    DocumentTable::moneyEntry('total', 'Total credit')->weight('bold'),
                    DocumentTable::moneyEntry('amount_applied', 'Applied to invoice balance'),
                    DocumentTable::moneyEntry('cost_total', 'Stock value returned'),
                ])
                ->columns(5),
            Infolists\Components\Section::make('Notes')
                ->schema([Infolists\Components\TextEntry::make('notes')->placeholder('-')])
                ->collapsible()
                ->collapsed(),
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['customer', 'invoice']);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCreditNotes::route('/'),
            'view' => Pages\ViewCreditNote::route('/{record}'),
        ];
    }
}
