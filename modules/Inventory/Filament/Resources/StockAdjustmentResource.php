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
use Modules\Core\Support\Money;
use Modules\Inventory\Filament\Resources\StockAdjustmentResource\Pages;
use Modules\Inventory\Models\Location;
use Modules\Inventory\Models\Product;
use Modules\Inventory\Models\StockAdjustment;

class StockAdjustmentResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = StockAdjustment::class;

    protected static ?string $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static ?string $navigationGroup = 'Inventory';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'number';

    protected static function module(): string
    {
        return 'inventory';
    }

    public static function canEdit(Model $record): bool
    {
        return $record instanceof StockAdjustment && $record->isDraft() && parent::canEdit($record);
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof StockAdjustment && $record->isDraft() && parent::canDelete($record);
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make()->schema([
                Forms\Components\Select::make('location_id')
                    ->label('Location')
                    ->options(fn () => Location::query()->active()->orderBy('name')->pluck('name', 'id'))
                    ->default(fn () => auth()->user()?->branch_id ?? Location::query()->value('id'))
                    ->required()
                    ->live(),
                Forms\Components\DatePicker::make('adjustment_date')->default(today())->required()->maxDate(today()),
                Forms\Components\Select::make('reason')->options(StockAdjustment::REASONS)->required()->live(),
                Forms\Components\Textarea::make('notes')->rows(2)->columnSpanFull(),
            ])->columns(3),

            Forms\Components\Section::make('Items')
                ->description(fn (Forms\Get $get) => $get('reason') === 'opening_stock'
                    ? 'Enter quantities on hand and their unit cost excluding VAT. The value is posted to Opening Balance Equity.'
                    : 'Use positive quantities for stock found or added and negative quantities for stock lost, damaged or used.')
                ->schema([
                    Forms\Components\Repeater::make('items')
                        ->relationship()
                        ->schema([
                            Forms\Components\Select::make('product_id')
                                ->label('Product')
                                ->options(fn () => Product::query()->active()->stockItems()->orderBy('name')->get()
                                    ->mapWithKeys(fn (Product $p) => [$p->id => "{$p->sku} · {$p->name}"]))
                                ->searchable()
                                ->required()
                                ->live()
                                ->distinct()
                                ->columnSpan(4),
                            Forms\Components\Placeholder::make('on_hand')
                                ->label('On hand')
                                ->content(function (Forms\Get $get) {
                                    $product = Product::find($get('product_id'));
                                    $location = $get('../../location_id');

                                    return $product && $location ? rtrim(rtrim(number_format($product->quantityAt((int) $location), 3), '0'), '.') ?: '0' : '—';
                                })
                                ->columnSpan(2),
                            Forms\Components\TextInput::make('quantity')
                                ->label('Change (+/−)')
                                ->numeric()
                                ->required()
                                ->notIn(['0'])
                                ->live(onBlur: true)
                                ->columnSpan(2),
                            Forms\Components\TextInput::make('unit_cost')
                                ->label('Unit cost')
                                ->numeric()
                                ->minValue(0)
                                ->prefix('KES')
                                ->helperText('Blank = current average cost')
                                ->visible(fn (Forms\Get $get) => (float) $get('quantity') > 0)
                                ->required(fn (Forms\Get $get) => $get('../../reason') === 'opening_stock')
                                ->columnSpan(2),
                            Forms\Components\TextInput::make('notes')->columnSpan(2),
                        ])
                        ->columns(12)
                        ->minItems(1)
                        ->defaultItems(1)
                        ->addActionLabel('Add product')
                        ->reorderable(false),
                ]),
        ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make()->schema([
                Infolists\Components\TextEntry::make('number'),
                Infolists\Components\TextEntry::make('status')->badge()->color(fn ($state) => $state === 'posted' ? 'success' : 'warning'),
                Infolists\Components\TextEntry::make('location.name')->label('Location'),
                Infolists\Components\TextEntry::make('adjustment_date')->date('d M Y'),
                Infolists\Components\TextEntry::make('reason')->formatStateUsing(fn ($state) => StockAdjustment::REASONS[$state] ?? $state),
                Infolists\Components\TextEntry::make('total_value')->label('Net value')->formatStateUsing(fn ($state) => Money::format($state)),
                Infolists\Components\TextEntry::make('creator.name')->label('Created by'),
                Infolists\Components\TextEntry::make('posted_at')->dateTime('d M Y H:i')->placeholder('Not posted'),
                Infolists\Components\TextEntry::make('notes')->columnSpanFull()->placeholder('—'),
            ])->columns(4),
            Infolists\Components\RepeatableEntry::make('items')->schema([
                Infolists\Components\TextEntry::make('product.name')->label('Product'),
                Infolists\Components\TextEntry::make('quantity')->formatStateUsing(fn ($state) => ($state > 0 ? '+' : '') . rtrim(rtrim(number_format((float) $state, 3), '0'), '.')),
                Infolists\Components\TextEntry::make('unit_cost')->formatStateUsing(fn ($state) => $state === null ? 'Average' : Money::format($state)),
                Infolists\Components\TextEntry::make('line_value')->label('Value')->formatStateUsing(fn ($state) => Money::format($state)),
                Infolists\Components\TextEntry::make('notes')->placeholder('—'),
            ])->columns(5)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('number')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('adjustment_date')->date('d M Y')->sortable(),
                Tables\Columns\TextColumn::make('location.name')->label('Location'),
                Tables\Columns\TextColumn::make('reason')->formatStateUsing(fn ($state) => StockAdjustment::REASONS[$state] ?? $state),
                Tables\Columns\TextColumn::make('total_value')->label('Net value')->alignEnd()->formatStateUsing(fn ($state) => Money::format($state)),
                Tables\Columns\TextColumn::make('status')->badge()->color(fn ($state) => $state === 'posted' ? 'success' : 'warning'),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(['draft' => 'Draft', 'posted' => 'Posted']),
                Tables\Filters\SelectFilter::make('reason')->options(StockAdjustment::REASONS),
                Tables\Filters\SelectFilter::make('location_id')->relationship('location', 'name')->label('Location'),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStockAdjustments::route('/'),
            'create' => Pages\CreateStockAdjustment::route('/create'),
            'view' => Pages\ViewStockAdjustment::route('/{record}'),
            'edit' => Pages\EditStockAdjustment::route('/{record}/edit'),
        ];
    }
}
