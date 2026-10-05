<?php

namespace Modules\Inventory\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Modules\Core\Filament\Concerns\ChecksModuleAccess;
use Modules\Core\Support\Money;
use Modules\Finance\Services\VatCalculationService;
use Modules\Inventory\Filament\Resources\ProductResource\Pages;
use Modules\Inventory\Filament\Resources\ProductResource\RelationManagers;
use Modules\Inventory\Models\Product;

class ProductResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = Product::class;

    protected static ?string $navigationIcon = 'heroicon-o-cube';

    protected static ?string $navigationGroup = 'Inventory';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    protected static function module(): string
    {
        return 'inventory';
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Group::make([
                Forms\Components\Section::make('Product')
                    ->schema([
                        Forms\Components\TextInput::make('name')->required()->maxLength(255)->columnSpanFull(),
                        Forms\Components\TextInput::make('sku')
                            ->label('SKU / item code')
                            ->required()
                            ->maxLength(64)
                            ->unique(ignoreRecord: true)
                            ->helperText('Your internal code. Saved in capitals.'),
                        Forms\Components\TextInput::make('barcode')->maxLength(64)->unique(ignoreRecord: true),
                        Forms\Components\Select::make('type')
                            ->options(Product::TYPES)
                            ->default(Product::TYPE_STOCK)
                            ->required()
                            ->live()
                            ->disabled(fn (?Product $record) => $record?->movements()->exists())
                            ->helperText('Services are sold without stock.'),
                        Forms\Components\Select::make('category_id')
                            ->relationship('category', 'name')
                            ->searchable()
                            ->preload()
                            ->createOptionForm([Forms\Components\TextInput::make('name')->required()]),
                        Forms\Components\Select::make('unit_id')
                            ->relationship('unit', 'name')
                            ->searchable()
                            ->preload()
                            ->required(fn (Forms\Get $get) => $get('type') === Product::TYPE_STOCK),
                        Forms\Components\Textarea::make('description')->rows(3)->columnSpanFull(),
                    ])->columns(2),
            ])->columnSpan(['lg' => 2]),

            Forms\Components\Group::make([
                Forms\Components\Section::make('Pricing & tax')
                    ->schema([
                        Forms\Components\TextInput::make('selling_price')
                            ->label('Selling price')
                            ->numeric()
                            ->minValue(0)
                            ->prefix('KES')
                            ->required()
                            ->helperText(fn () => app(\Modules\Core\Services\Settings::class)->get('finance.prices_include_vat', true)
                                ? 'Including VAT.' : 'Excluding VAT.'),
                        Forms\Components\Select::make('tax_category')
                            ->label('VAT')
                            ->options(VatCalculationService::categoryOptions())
                            ->default(VatCalculationService::STANDARD)
                            ->required(),
                        Forms\Components\Placeholder::make('cost_price')
                            ->label('Average cost (excl. VAT)')
                            ->content(fn (?Product $record) => Money::format($record?->cost_price ?? 0))
                            ->helperText('Updated automatically from goods received.'),
                    ]),
                Forms\Components\Section::make('Reordering')
                    ->schema([
                        Forms\Components\TextInput::make('reorder_level')->numeric()->minValue(0)->default(0)
                            ->helperText('Alert when total stock falls to this level.'),
                        Forms\Components\TextInput::make('reorder_quantity')->numeric()->minValue(0)->default(0),
                    ])
                    ->visible(fn (Forms\Get $get) => $get('type') !== Product::TYPE_SERVICE),
                Forms\Components\Section::make()
                    ->schema([Forms\Components\Toggle::make('is_active')->label('Active (available for sale and purchase)')->default(true)]),
            ])->columnSpan(['lg' => 1]),
        ])->columns(3);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['category', 'unit'])->withSum('stocks as on_hand', 'quantity'))
            ->columns([
                Tables\Columns\TextColumn::make('sku')->label('SKU')->searchable()->sortable()->copyable(),
                Tables\Columns\TextColumn::make('name')->searchable()->sortable()->wrap()
                    ->description(fn (Product $record) => $record->barcode),
                Tables\Columns\TextColumn::make('category.name')->sortable()->toggleable(),
                Tables\Columns\TextColumn::make('on_hand')
                    ->label('On hand')
                    ->alignEnd()
                    ->state(fn (Product $record) => $record->isStockItem() ? rtrim(rtrim(number_format((float) $record->on_hand, 3), '0'), '.') . ' ' . ($record->unit?->short_name) : '—')
                    ->color(fn (Product $record) => $record->isStockItem() && (float) $record->on_hand <= (float) $record->reorder_level ? 'danger' : null),
                Tables\Columns\TextColumn::make('cost_price')->label('Avg cost')->alignEnd()
                    ->formatStateUsing(fn ($state) => Money::format($state))->toggleable(),
                Tables\Columns\TextColumn::make('selling_price')->label('Price')->alignEnd()->sortable()
                    ->formatStateUsing(fn ($state) => Money::format($state)),
                Tables\Columns\TextColumn::make('tax_category')->label('VAT')->badge()
                    ->formatStateUsing(fn ($state) => match ($state) { 'standard' => '16%', 'zero_rated' => '0%', default => 'Exempt' })
                    ->color(fn ($state) => $state === 'standard' ? 'info' : 'gray'),
                Tables\Columns\IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->defaultSort('name')
            ->filters([
                Tables\Filters\SelectFilter::make('category_id')->relationship('category', 'name')->label('Category'),
                Tables\Filters\SelectFilter::make('type')->options(Product::TYPES),
                Tables\Filters\SelectFilter::make('tax_category')->label('VAT')->options(VatCalculationService::categoryOptions()),
                Tables\Filters\Filter::make('low_stock')->label('At or below reorder level')
                    ->query(fn (Builder $query) => $query->lowStock()),
                Tables\Filters\TernaryFilter::make('is_active')->label('Active'),
                Tables\Filters\TrashedFilter::make(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()
                    ->before(function (Product $record, Tables\Actions\DeleteAction $action) {
                        if ($record->total_stock != 0) {
                            \Filament\Notifications\Notification::make()->danger()
                                ->title('This product still has stock.')
                                ->body('Adjust its stock to zero or deactivate it instead.')->send();
                            $action->cancel();
                        }
                    }),
                Tables\Actions\RestoreAction::make(),
            ])
            ->bulkActions([]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\StocksRelationManager::class,
            RelationManagers\MovementsRelationManager::class,
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'sku', 'barcode'];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProducts::route('/'),
            'create' => Pages\CreateProduct::route('/create'),
            'edit' => Pages\EditProduct::route('/{record}/edit'),
        ];
    }
}
