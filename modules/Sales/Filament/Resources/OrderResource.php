<?php

namespace Modules\Sales\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Filament\Concerns\ChecksModuleAccess;
use Modules\Sales\Filament\Resources\OrderResource\Pages;
use Modules\Sales\Filament\Support\DocumentForm;
use Modules\Sales\Filament\Support\DocumentTable;
use Modules\Sales\Models\Order;

class OrderResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = Order::class;

    protected static ?string $navigationIcon = 'heroicon-o-shopping-cart';

    protected static ?string $navigationGroup = 'Sales';

    protected static ?string $navigationLabel = 'Sales Orders';

    protected static ?string $modelLabel = 'sales order';

    protected static ?int $navigationSort = 20;

    protected static ?string $recordTitleAttribute = 'number';

    protected static function module(): string
    {
        return 'sales';
    }

    public static function canEdit(Model $record): bool
    {
        return static::userCan(static::managePermission()) && $record->isEditable();
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        return $form->schema(DocumentForm::schema([
            Forms\Components\DatePicker::make('order_date')->label('Order date')->required()->default(today())->native(false)->displayFormat('d M Y'),
            Forms\Components\DatePicker::make('expected_delivery_date')->label('Expected delivery')->native(false)->displayFormat('d M Y'),
        ], 'Customer LPO number'));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('number')->searchable()->sortable()->weight('bold'),
                Tables\Columns\TextColumn::make('customer.name')->label('Customer')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('reference')->label('LPO')->searchable()->toggleable(),
                Tables\Columns\TextColumn::make('order_date')->label('Date')->date('d M Y')->sortable(),
                Tables\Columns\TextColumn::make('expected_delivery_date')->label('Delivery')->date('d M Y')->sortable()->toggleable(),
                DocumentTable::money('total', 'Total'),
                DocumentTable::status(Order::class),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                DocumentTable::statusFilter(Order::class),
                DocumentTable::dateFilter('order_date', 'Order date'),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make()
                ->schema([
                    Infolists\Components\TextEntry::make('number')->label('Order no.')->weight('bold'),
                    DocumentTable::statusEntry(Order::class),
                    Infolists\Components\TextEntry::make('customer.name')->label('Customer'),
                    Infolists\Components\TextEntry::make('reference')->label('Customer LPO')->placeholder('-'),
                    Infolists\Components\TextEntry::make('order_date')->label('Order date')->date('d M Y'),
                    Infolists\Components\TextEntry::make('expected_delivery_date')->label('Expected delivery')->date('d M Y')->placeholder('-'),
                    Infolists\Components\TextEntry::make('location.name')->label('Stock location')->placeholder('-'),
                    Infolists\Components\TextEntry::make('quotation.number')->label('From quotation')->placeholder('-'),
                    Infolists\Components\TextEntry::make('invoice.number')->label('Invoice')
                        ->state(fn (Order $record) => $record->invoice?->displayNumber())->placeholder('-'),
                    Infolists\Components\TextEntry::make('cancel_reason')->label('Cancellation reason')->visible(fn (Order $record) => filled($record->cancel_reason)),
                ])
                ->columns(4),
            Infolists\Components\Section::make('Lines')->schema([DocumentTable::linesEntry()]),
            Infolists\Components\Section::make('Totals')->schema(DocumentTable::totalsEntries())->columns(4),
            Infolists\Components\Section::make('Notes')
                ->schema([
                    Infolists\Components\TextEntry::make('notes')->placeholder('-'),
                    Infolists\Components\TextEntry::make('terms')->placeholder('-'),
                ])
                ->columns(2)
                ->collapsible(),
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['customer']);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOrders::route('/'),
            'create' => Pages\CreateOrder::route('/create'),
            'view' => Pages\ViewOrder::route('/{record}'),
            'edit' => Pages\EditOrder::route('/{record}/edit'),
        ];
    }
}
