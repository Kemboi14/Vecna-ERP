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
use Illuminate\Support\Carbon;
use Modules\Core\Filament\Concerns\ChecksModuleAccess;
use Modules\Core\Support\Money;
use Modules\CRM\Models\Supplier;
use Modules\Finance\Models\Account;
use Modules\Finance\Services\VatCalculationService;
use Modules\Inventory\Models\Location;
use Modules\Inventory\Models\Product;
use Modules\Purchasing\Filament\Concerns\InteractsWithPurchasing;
use Modules\Purchasing\Filament\Resources\BillResource\Pages;
use Modules\Purchasing\Models\Bill;
use Modules\Purchasing\Models\BillItem;
use Modules\Purchasing\Models\GoodsReceivedItem;
use Modules\Purchasing\Models\PurchaseOrder;
use Modules\Purchasing\Services\BillService;

class BillResource extends Resource
{
    use ChecksModuleAccess;
    use InteractsWithPurchasing;

    protected static ?string $model = Bill::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-currency-dollar';

    protected static ?string $navigationGroup = 'Purchasing';

    protected static ?string $navigationLabel = 'Supplier Bills';

    protected static ?string $modelLabel = 'supplier bill';

    protected static ?string $slug = 'supplier-bills';

    protected static ?int $navigationSort = 30;

    protected static ?string $recordTitleAttribute = 'number';

    protected static function module(): string
    {
        return 'purchasing';
    }

    public static function canEdit(Model $record): bool
    {
        return $record instanceof Bill && $record->isDraft() && static::userCan(static::managePermission());
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof Bill && $record->isDraft() && static::userCan(static::managePermission());
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Supplier invoice')
                ->schema([
                    Forms\Components\Select::make('supplier_id')
                        ->label('Supplier')
                        ->options(fn () => Supplier::query()->orderBy('name')->pluck('name', 'id'))
                        ->searchable()
                        ->required()
                        ->live()
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::setDueDate($get, $set)),
                    Forms\Components\TextInput::make('supplier_invoice_number')->label("Supplier's invoice no.")->required()->maxLength(100),
                    Forms\Components\DatePicker::make('supplier_invoice_date')->label('Invoice date')->default(today())->required()
                        ->native(false)->displayFormat('d M Y')->live()
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::setDueDate($get, $set)),
                    Forms\Components\DatePicker::make('bill_date')->label('Posting date')->default(today())->required()->native(false)->displayFormat('d M Y')
                        ->helperText('Date the bill is recorded in the ledger and VAT register.'),
                    Forms\Components\DatePicker::make('due_date')->required()->native(false)->displayFormat('d M Y')->afterOrEqual('supplier_invoice_date'),
                    Forms\Components\Select::make('location_id')
                        ->label('Receive stock into')
                        ->helperText('Needed only for goods billed without a goods received note.')
                        ->options(fn () => Location::query()->active()->orderBy('name')->pluck('name', 'id'))
                        ->searchable(),
                    Forms\Components\Select::make('purchase_order_id')
                        ->label('Purchase order')
                        ->options(fn () => PurchaseOrder::query()->latest('id')->limit(200)->pluck('number', 'id'))
                        ->searchable()
                        ->disabled()
                        ->dehydrated(),
                    Forms\Components\Hidden::make('goods_received_id'),
                    Forms\Components\TextInput::make('withholding_tax_amount')->label('Withholding tax deducted')->numeric()->minValue(0)->default(0)->prefix('KES')->live(onBlur: true)
                        ->helperText('Withheld from the supplier and payable to KRA.'),
                ])->columns(3),

            Forms\Components\Section::make('Lines')
                ->description('Unit costs exclude VAT. Lines matched to a goods received note clear GRNI; any price difference goes to purchase price variance.')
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
                        ->content(fn (Get $get) => static::totalsSummary($get('lines'), (float) $get('withholding_tax_amount'))),
                ]),

            Forms\Components\Textarea::make('notes')->rows(2)->columnSpanFull(),
        ]);
    }

    /** @return array<int, Forms\Components\Component> */
    public static function lineSchema(): array
    {
        return [
            Forms\Components\Hidden::make('goods_received_item_id'),
            Forms\Components\Hidden::make('purchase_order_item_id'),
            Forms\Components\Select::make('line_type')->label('Type')->options(BillItem::TYPES)->default(BillItem::TYPE_PRODUCT)->required()->live()
                ->disabled(fn (Get $get) => filled($get('goods_received_item_id')) || filled($get('purchase_order_item_id')))->dehydrated()
                ->columnSpan(2),
            Forms\Components\Select::make('product_id')
                ->label('Product')
                ->options(fn () => Product::query()->active()->orderBy('name')->get()->mapWithKeys(fn (Product $p) => [$p->id => "{$p->name} ({$p->sku})"]))
                ->searchable()
                ->visible(fn (Get $get) => $get('line_type') !== BillItem::TYPE_EXPENSE)
                ->required(fn (Get $get) => $get('line_type') !== BillItem::TYPE_EXPENSE)
                ->disabled(fn (Get $get) => filled($get('goods_received_item_id')) || filled($get('purchase_order_item_id')))->dehydrated()
                ->live()
                ->afterStateUpdated(function ($state, Set $set) {
                    if ($product = Product::query()->find($state)) {
                        $set('tax_category', $product->tax_category);
                        $set('unit_cost', (float) $product->cost_price ?: null);
                    }
                })
                ->helperText(fn (Get $get) => ($i = GoodsReceivedItem::query()->with('goodsReceived')->find($get('goods_received_item_id')))
                    ? "Matched to {$i->goodsReceived?->number} at " . Money::format($i->unit_cost) . ' per unit'
                    : null)
                ->columnSpan(3),
            Forms\Components\Select::make('account_id')
                ->label('Expense account')
                ->options(fn () => static::expenseAccountOptions())
                ->searchable()
                ->visible(fn (Get $get) => $get('line_type') === BillItem::TYPE_EXPENSE)
                ->required(fn (Get $get) => $get('line_type') === BillItem::TYPE_EXPENSE)
                ->columnSpan(3),
            Forms\Components\TextInput::make('description')->maxLength(255)
                ->visible(fn (Get $get) => $get('line_type') === BillItem::TYPE_EXPENSE)->columnSpan(12)->columnStart(1),
            Forms\Components\TextInput::make('quantity')->label('Qty')->numeric()->minValue(0)->default(1)->required()->live(onBlur: true)->columnSpan(1),
            Forms\Components\TextInput::make('unit_cost')->label('Unit cost')->numeric()->minValue(0)->required()->live(onBlur: true)->columnSpan(2),
            Forms\Components\TextInput::make('discount_percent')->label('Disc. %')->numeric()->minValue(0)->maxValue(100)->default(0)->live(onBlur: true)->columnSpan(1),
            Forms\Components\Select::make('tax_category')->label('VAT')->options(VatCalculationService::categoryOptions())->default('standard')->required()->live()->columnSpan(1),
            Forms\Components\Placeholder::make('amount')->label('Amount')
                ->content(fn (Get $get) => static::lineAmount($get('quantity'), $get('unit_cost'), $get('discount_percent'), $get('tax_category')))
                ->columnSpan(2),
        ];
    }

    /** @return array<int, string> */
    public static function expenseAccountOptions(): array
    {
        return Account::query()->postable()
            ->where('is_cash_account', false)
            ->where(fn (Builder $q) => $q->where('type', 'expense')->orWhere('subtype', 'fixed_asset')->orWhere('system_key', 'prepayments'))
            ->where(fn (Builder $q) => $q->whereNull('system_key')->orWhereNotIn('system_key', ['cogs', 'inventory_adjustments', 'purchase_price_variance', 'rounding', 'accumulated_depreciation']))
            ->orderBy('code')
            ->get()
            ->mapWithKeys(fn (Account $a) => [$a->id => "{$a->code} · {$a->name}"])
            ->all();
    }

    protected static function setDueDate(Get $get, Set $set): void
    {
        $supplier = Supplier::query()->find($get('supplier_id'));

        if ($supplier && $get('supplier_invoice_date')) {
            $set('due_date', Carbon::parse($get('supplier_invoice_date'))->addDays(app(BillService::class)->termsDays($supplier))->toDateString());
        }
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('number')->searchable()->sortable()->weight('bold'),
                Tables\Columns\TextColumn::make('supplier.name')->label('Supplier')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('supplier_invoice_number')->label('Supplier invoice')->searchable(),
                Tables\Columns\TextColumn::make('bill_date')->date('d M Y')->sortable(),
                Tables\Columns\TextColumn::make('due_date')->date('d M Y')->sortable()
                    ->color(fn (Bill $record) => $record->isOverdue() ? 'danger' : null),
                Tables\Columns\TextColumn::make('total')->formatStateUsing(fn ($state) => Money::format($state))->alignEnd()->sortable(),
                Tables\Columns\TextColumn::make('balance_due')->label('Balance')->formatStateUsing(fn ($state) => Money::format($state))->alignEnd()->sortable(),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => Bill::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => Bill::STATUS_COLORS[$state] ?? 'gray'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(Bill::STATUSES)->multiple(),
                Tables\Filters\SelectFilter::make('supplier_id')->label('Supplier')->options(fn () => Supplier::query()->orderBy('name')->pluck('name', 'id'))->searchable(),
                Tables\Filters\Filter::make('overdue')->label('Overdue only')->query(fn (Builder $q) => $q->overdue())->toggle(),
                PurchaseOrderResource::dateFilter('bill_date'),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function fillData(Bill $bill, array $data): array
    {
        $data['lines'] = $bill->items()->get()->map(fn (BillItem $i) => [
            'line_type' => $i->line_type,
            'goods_received_item_id' => $i->goods_received_item_id,
            'purchase_order_item_id' => $i->purchase_order_item_id,
            'product_id' => $i->product_id,
            'account_id' => $i->account_id,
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
            'index' => Pages\ListBills::route('/'),
            'create' => Pages\CreateBill::route('/create'),
            'view' => Pages\ViewBill::route('/{record}'),
            'edit' => Pages\EditBill::route('/{record}/edit'),
        ];
    }
}
