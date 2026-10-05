<?php

namespace Modules\Purchasing\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Filament\Concerns\ChecksModuleAccess;
use Modules\Core\Support\Money;
use Modules\CRM\Models\Supplier;
use Modules\Finance\Services\VatCalculationService;
use Modules\Inventory\Models\Location;
use Modules\Inventory\Models\Product;
use Modules\Purchasing\Filament\Concerns\InteractsWithPurchasing;
use Modules\Purchasing\Filament\Resources\PurchaseOrderResource\Pages;
use Modules\Purchasing\Models\PurchaseOrder;

class PurchaseOrderResource extends Resource
{
    use ChecksModuleAccess;
    use InteractsWithPurchasing;

    protected static ?string $model = PurchaseOrder::class;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $navigationGroup = 'Purchasing';

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'number';

    protected static function module(): string
    {
        return 'purchasing';
    }

    public static function canEdit(Model $record): bool
    {
        return $record instanceof PurchaseOrder && $record->isDraft() && static::userCan(static::managePermission());
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof PurchaseOrder && $record->isDraft() && static::userCan(static::managePermission());
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Order')
                ->schema([
                    Forms\Components\Select::make('supplier_id')
                        ->label('Supplier')
                        ->options(fn () => Supplier::query()->active()->orderBy('name')->pluck('name', 'id'))
                        ->searchable()
                        ->required(),
                    Forms\Components\Select::make('location_id')
                        ->label('Deliver to')
                        ->options(fn () => Location::query()->active()->orderBy('name')->pluck('name', 'id'))
                        ->searchable()
                        ->required(),
                    Forms\Components\DatePicker::make('order_date')->default(today())->required()->native(false)->displayFormat('d M Y'),
                    Forms\Components\DatePicker::make('expected_date')->label('Expected delivery')->native(false)->displayFormat('d M Y')
                        ->afterOrEqual('order_date'),
                    Forms\Components\TextInput::make('supplier_reference')->label('Supplier quote / reference')->maxLength(100),
                ])->columns(3),

            Forms\Components\Section::make('Lines')
                ->description('Unit costs exclude VAT.')
                ->schema([
                    Forms\Components\Repeater::make('lines')
                        ->hiddenLabel()
                        ->schema(static::lineSchema())
                        ->columns(12)
                        ->defaultItems(1)
                        ->minItems(1)
                        ->reorderable(false)
                        ->addActionLabel('Add line')
                        ->live(),
                    Forms\Components\Placeholder::make('totals')
                        ->hiddenLabel()
                        ->content(fn (Get $get) => static::totalsSummary($get('lines'))),
                ]),

            Forms\Components\Section::make('Notes')
                ->schema([
                    Forms\Components\Textarea::make('notes')->rows(2),
                    Forms\Components\Textarea::make('terms')->label('Terms printed on the order')->rows(2),
                ])->columns(2)->collapsible(),
        ]);
    }

    /** @return array<int, Forms\Components\Component> */
    public static function lineSchema(): array
    {
        return [
            Forms\Components\Select::make('product_id')
                ->label('Product')
                ->options(fn () => Product::query()->active()->orderBy('name')->get()->mapWithKeys(fn (Product $p) => [$p->id => "{$p->name} ({$p->sku})"]))
                ->searchable()
                ->required()
                ->live()
                ->afterStateUpdated(function ($state, Set $set) {
                    if ($product = Product::query()->find($state)) {
                        $set('unit_cost', (float) $product->cost_price ?: null);
                        $set('tax_category', $product->tax_category);
                        $set('description', $product->name);
                    }
                })
                ->columnSpan(4),
            Forms\Components\TextInput::make('quantity')->numeric()->minValue(0.001)->default(1)->required()->live(onBlur: true)->columnSpan(2),
            Forms\Components\TextInput::make('unit_cost')->label('Unit cost')->numeric()->minValue(0)->required()->live(onBlur: true)->columnSpan(2),
            Forms\Components\TextInput::make('discount_percent')->label('Disc. %')->numeric()->minValue(0)->maxValue(100)->default(0)->live(onBlur: true)->columnSpan(1),
            Forms\Components\Select::make('tax_category')->label('VAT')->options(VatCalculationService::categoryOptions())->default('standard')->required()->live()->columnSpan(1),
            Forms\Components\Placeholder::make('amount')->label('Amount')
                ->content(fn (Get $get) => static::lineAmount($get('quantity'), $get('unit_cost'), $get('discount_percent'), $get('tax_category')))
                ->columnSpan(2),
            Forms\Components\Hidden::make('description'),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('number')->searchable()->sortable()->weight('bold'),
                Tables\Columns\TextColumn::make('supplier.name')->label('Supplier')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('order_date')->date('d M Y')->sortable(),
                Tables\Columns\TextColumn::make('expected_date')->label('Expected')->date('d M Y')->sortable()->toggleable(),
                Tables\Columns\TextColumn::make('total')->formatStateUsing(fn ($state) => Money::format($state))->alignEnd()->sortable(),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => PurchaseOrder::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => PurchaseOrder::STATUS_COLORS[$state] ?? 'gray'),
                Tables\Columns\TextColumn::make('billing_status')->label('Billing')->badge()
                    ->formatStateUsing(fn ($state) => PurchaseOrder::BILLING_STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) { 'billed' => 'success', 'partially_billed' => 'warning', default => 'gray' }),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(PurchaseOrder::STATUSES)->multiple(),
                Tables\Filters\SelectFilter::make('supplier_id')->label('Supplier')->options(fn () => Supplier::query()->orderBy('name')->pluck('name', 'id'))->searchable(),
                static::dateFilter('order_date'),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function dateFilter(string $column): Tables\Filters\Filter
    {
        return Tables\Filters\Filter::make($column)
            ->form([
                Forms\Components\DatePicker::make('from')->native(false)->displayFormat('d M Y'),
                Forms\Components\DatePicker::make('until')->native(false)->displayFormat('d M Y'),
            ])
            ->query(fn (Builder $query, array $data) => $query
                ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->whereDate($column, '>=', $d))
                ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->whereDate($column, '<=', $d)));
    }

    /** Form state for an existing order (lines are not a relationship field: the service saves them). */
    public static function fillData(PurchaseOrder $order, array $data): array
    {
        $data['lines'] = $order->items()->get()->map(fn ($i) => [
            'product_id' => $i->product_id,
            'description' => $i->description,
            'quantity' => (float) $i->quantity,
            'unit_cost' => (float) $i->unit_cost,
            'discount_percent' => (float) $i->discount_percent,
            'tax_category' => $i->tax_category,
        ])->all();

        return $data;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPurchaseOrders::route('/'),
            'create' => Pages\CreatePurchaseOrder::route('/create'),
            'view' => Pages\ViewPurchaseOrder::route('/{record}'),
            'edit' => Pages\EditPurchaseOrder::route('/{record}/edit'),
        ];
    }
}
