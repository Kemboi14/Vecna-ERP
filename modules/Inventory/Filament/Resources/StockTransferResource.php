<?php

namespace Modules\Inventory\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Filament\Concerns\ChecksModuleAccess;
use Modules\Inventory\Filament\Resources\StockTransferResource\Pages;
use Modules\Inventory\Models\Location;
use Modules\Inventory\Models\Product;
use Modules\Inventory\Models\StockTransfer;

class StockTransferResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = StockTransfer::class;

    protected static ?string $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static ?string $navigationGroup = 'Inventory';

    protected static ?int $navigationSort = 4;

    protected static ?string $recordTitleAttribute = 'number';

    protected static function module(): string
    {
        return 'inventory';
    }

    public static function canEdit(Model $record): bool
    {
        return $record instanceof StockTransfer && $record->status === StockTransfer::STATUS_DRAFT && parent::canEdit($record);
    }

    public static function canDelete(Model $record): bool
    {
        return static::canEdit($record);
    }

    public static function form(Form $form): Form
    {
        $locations = fn () => Location::query()->active()->orderBy('name')->pluck('name', 'id');

        return $form->schema([
            Forms\Components\Section::make()->schema([
                Forms\Components\Select::make('from_location_id')->label('From')->options($locations)->required()->live(),
                Forms\Components\Select::make('to_location_id')->label('To')->options($locations)->required()
                    ->different('from_location_id'),
                Forms\Components\DatePicker::make('transfer_date')->default(today())->required()->maxDate(today()),
                Forms\Components\Textarea::make('notes')->rows(2)->columnSpanFull(),
            ])->columns(3),
            Forms\Components\Section::make('Items')->schema([
                Forms\Components\Repeater::make('items')
                    ->relationship()
                    ->schema([
                        Forms\Components\Select::make('product_id')
                            ->label('Product')
                            ->options(fn () => Product::query()->active()->stockItems()->orderBy('name')->get()
                                ->mapWithKeys(fn (Product $p) => [$p->id => "{$p->sku} · {$p->name}"]))
                            ->searchable()->required()->live()->distinct()->columnSpan(6),
                        Forms\Components\Placeholder::make('available')
                            ->content(function (Forms\Get $get) {
                                $product = Product::find($get('product_id'));
                                $from = $get('../../from_location_id');

                                return $product && $from ? rtrim(rtrim(number_format($product->quantityAt((int) $from), 3), '0'), '.') ?: '0' : '—';
                            })->columnSpan(3),
                        Forms\Components\TextInput::make('quantity')->numeric()->minValue(0.001)->required()->columnSpan(3),
                    ])
                    ->columns(12)->minItems(1)->defaultItems(1)->addActionLabel('Add product')->reorderable(false),
            ]),
        ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make()->schema([
                Infolists\Components\TextEntry::make('number'),
                Infolists\Components\TextEntry::make('status')->badge()->color(fn ($state) => $state === 'completed' ? 'success' : 'warning'),
                Infolists\Components\TextEntry::make('fromLocation.name')->label('From'),
                Infolists\Components\TextEntry::make('toLocation.name')->label('To'),
                Infolists\Components\TextEntry::make('transfer_date')->date('d M Y'),
                Infolists\Components\TextEntry::make('creator.name')->label('Created by'),
                Infolists\Components\TextEntry::make('completed_at')->dateTime('d M Y H:i')->placeholder('Not completed'),
                Infolists\Components\TextEntry::make('notes')->placeholder('—'),
            ])->columns(4),
            Infolists\Components\RepeatableEntry::make('items')->schema([
                Infolists\Components\TextEntry::make('product.name')->label('Product'),
                Infolists\Components\TextEntry::make('quantity')->formatStateUsing(fn ($state) => rtrim(rtrim(number_format((float) $state, 3), '0'), '.')),
            ])->columns(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('number')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('transfer_date')->date('d M Y')->sortable(),
                Tables\Columns\TextColumn::make('fromLocation.name')->label('From'),
                Tables\Columns\TextColumn::make('toLocation.name')->label('To'),
                Tables\Columns\TextColumn::make('items_count')->counts('items')->label('Lines')->alignEnd(),
                Tables\Columns\TextColumn::make('status')->badge()->color(fn ($state) => $state === 'completed' ? 'success' : 'warning'),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(['draft' => 'Draft', 'completed' => 'Completed']),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStockTransfers::route('/'),
            'create' => Pages\CreateStockTransfer::route('/create'),
            'view' => Pages\ViewStockTransfer::route('/{record}'),
            'edit' => Pages\EditStockTransfer::route('/{record}/edit'),
        ];
    }
}
