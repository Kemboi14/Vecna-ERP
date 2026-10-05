<?php

namespace Modules\Purchasing\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Filament\Concerns\ChecksModuleAccess;
use Modules\Core\Support\Money;
use Modules\CRM\Models\Supplier;
use Modules\Inventory\Models\Location;
use Modules\Inventory\Models\Product;
use Modules\Purchasing\Filament\Resources\GoodsReceivedResource\Pages;
use Modules\Purchasing\Models\GoodsReceived;
use Modules\Purchasing\Models\PurchaseOrder;
use Modules\Purchasing\Models\PurchaseOrderItem;
use Modules\Purchasing\Services\GoodsReceiptService;

class GoodsReceivedResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = GoodsReceived::class;

    protected static ?string $navigationIcon = 'heroicon-o-truck';

    protected static ?string $navigationGroup = 'Purchasing';

    protected static ?string $navigationLabel = 'Goods Received';

    protected static ?string $modelLabel = 'goods received note';

    protected static ?string $pluralModelLabel = 'goods received notes';

    protected static ?string $slug = 'goods-received';

    protected static ?int $navigationSort = 20;

    protected static ?string $recordTitleAttribute = 'number';

    protected static function module(): string
    {
        return 'purchasing';
    }

    public static function canEdit(Model $record): bool
    {
        return $record instanceof GoodsReceived && $record->isDraft() && static::userCan(static::managePermission());
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof GoodsReceived && $record->isDraft() && static::userCan(static::managePermission());
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Delivery')
                ->schema([
                    Forms\Components\Select::make('purchase_order_id')
                        ->label('Purchase order')
                        ->helperText('Leave empty for goods received without an order.')
                        ->options(fn () => PurchaseOrder::query()->open()->with('supplier')->latest('id')->get()
                            ->mapWithKeys(fn (PurchaseOrder $po) => [$po->id => "{$po->number} - {$po->supplier?->name}"]))
                        ->searchable()
                        ->live()
                        ->afterStateUpdated(function ($state, Set $set) {
                            if ($order = PurchaseOrder::query()->find($state)) {
                                $prefill = app(GoodsReceiptService::class)->fromPurchaseOrder($order);
                                $set('supplier_id', $order->supplier_id);
                                $order->location_id && $set('location_id', $order->location_id);
                                $set('lines', $prefill['lines']);
                            }
                        }),
                    Forms\Components\Select::make('supplier_id')
                        ->label('Supplier')
                        ->options(fn () => Supplier::query()->orderBy('name')->pluck('name', 'id'))
                        ->searchable()
                        ->required()
                        ->disabled(fn (Get $get) => filled($get('purchase_order_id')))
                        ->dehydrated(),
                    Forms\Components\Select::make('location_id')
                        ->label('Received into')
                        ->options(fn () => Location::query()->active()->orderBy('name')->pluck('name', 'id'))
                        ->searchable()
                        ->required(),
                    Forms\Components\DatePicker::make('received_date')->default(today())->required()->native(false)->displayFormat('d M Y')->maxDate(fn () => today()->endOfDay()),
                    Forms\Components\TextInput::make('delivery_note_number')->label('Supplier delivery note no.')->maxLength(100),
                ])->columns(3),

            Forms\Components\Section::make('Items received')
                ->description('Enter the quantity actually received. Unit cost is the net cost excluding VAT.')
                ->schema([
                    Forms\Components\Repeater::make('lines')
                        ->hiddenLabel()
                        ->schema([
                            Forms\Components\Hidden::make('purchase_order_item_id'),
                            Forms\Components\Hidden::make('description'),
                            Forms\Components\Select::make('product_id')
                                ->label('Product')
                                ->options(fn () => Product::query()->active()->stockItems()->orderBy('name')->get()->mapWithKeys(fn (Product $p) => [$p->id => "{$p->name} ({$p->sku})"]))
                                ->searchable()
                                ->required()
                                ->disabled(fn (Get $get) => filled($get('purchase_order_item_id')))
                                ->dehydrated()
                                ->live()
                                ->afterStateUpdated(fn ($state, Set $set) => ($p = Product::query()->find($state)) ? $set('unit_cost', (float) $p->cost_price) : null)
                                ->columnSpan(5),
                            Forms\Components\TextInput::make('quantity')->label('Qty received')->numeric()->minValue(0)->required()->live(onBlur: true)
                                ->helperText(fn (Get $get) => ($item = PurchaseOrderItem::query()->find($get('purchase_order_item_id')))
                                    ? 'Ordered ' . (float) $item->quantity . ', received so far ' . (float) $item->quantity_received
                                    : null)
                                ->columnSpan(2),
                            Forms\Components\TextInput::make('unit_cost')->label('Unit cost')->numeric()->minValue(0)->required()->live(onBlur: true)->columnSpan(2),
                            Forms\Components\Placeholder::make('value')->label('Value')
                                ->content(fn (Get $get) => Money::format((float) $get('quantity') * (float) $get('unit_cost')))
                                ->columnSpan(3),
                        ])
                        ->columns(12)
                        ->defaultItems(1)
                        ->minItems(1)
                        ->reorderable(false)
                        ->addActionLabel('Add item')
                        ->live(),
                    Forms\Components\Placeholder::make('total')
                        ->hiddenLabel()
                        ->content(fn (Get $get) => 'Total value received: ' . Money::format(collect($get('lines') ?? [])->sum(fn ($l) => round((float) ($l['quantity'] ?? 0) * (float) ($l['unit_cost'] ?? 0), 2)))),
                ]),

            Forms\Components\Textarea::make('notes')->rows(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('number')->searchable()->sortable()->weight('bold'),
                Tables\Columns\TextColumn::make('supplier.name')->label('Supplier')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('purchaseOrder.number')->label('PO')->searchable()->placeholder('-'),
                Tables\Columns\TextColumn::make('location.name')->label('Location'),
                Tables\Columns\TextColumn::make('received_date')->date('d M Y')->sortable(),
                Tables\Columns\TextColumn::make('total_value')->label('Value')->formatStateUsing(fn ($state) => Money::format($state))->alignEnd(),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => GoodsReceived::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => GoodsReceived::STATUS_COLORS[$state] ?? 'gray'),
                Tables\Columns\TextColumn::make('billing_status')->label('Billing')->badge()
                    ->formatStateUsing(fn ($state) => GoodsReceived::BILLING_STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) { 'billed' => 'success', 'partially_billed' => 'warning', default => 'gray' }),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(GoodsReceived::STATUSES),
                Tables\Filters\SelectFilter::make('billing_status')->label('Billing')->options(GoodsReceived::BILLING_STATUSES),
                Tables\Filters\SelectFilter::make('supplier_id')->label('Supplier')->options(fn () => Supplier::query()->orderBy('name')->pluck('name', 'id'))->searchable(),
                PurchaseOrderResource::dateFilter('received_date'),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function fillData(GoodsReceived $grn, array $data): array
    {
        $data['lines'] = $grn->items()->get()->map(fn ($i) => [
            'purchase_order_item_id' => $i->purchase_order_item_id,
            'product_id' => $i->product_id,
            'description' => $i->description,
            'quantity' => (float) $i->quantity,
            'unit_cost' => (float) $i->unit_cost,
        ])->all();

        return $data;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListGoodsReceived::route('/'),
            'create' => Pages\CreateGoodsReceived::route('/create'),
            'view' => Pages\ViewGoodsReceived::route('/{record}'),
            'edit' => Pages\EditGoodsReceived::route('/{record}/edit'),
        ];
    }
}
