<?php

namespace Modules\Purchasing\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Filament\Concerns\ChecksModuleAccess;
use Modules\Core\Support\Money;
use Modules\CRM\Models\Supplier;
use Modules\Finance\Models\Account;
use Modules\Purchasing\Filament\Resources\BillPaymentResource\Pages;
use Modules\Purchasing\Models\Bill;
use Modules\Purchasing\Models\BillPayment;

class BillPaymentResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = BillPayment::class;

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationGroup = 'Purchasing';

    protected static ?string $navigationLabel = 'Supplier Payments';

    protected static ?string $modelLabel = 'supplier payment';

    protected static ?string $slug = 'supplier-payments';

    protected static ?int $navigationSort = 40;

    protected static ?string $recordTitleAttribute = 'number';

    protected static function module(): string
    {
        return 'purchasing';
    }

    /** Payments are posted immediately; corrections are made by voiding. */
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

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Payment')
                ->schema([
                    Forms\Components\Select::make('supplier_id')
                        ->label('Supplier')
                        ->options(fn () => Supplier::query()->orderBy('name')->pluck('name', 'id'))
                        ->searchable()
                        ->required()
                        ->live()
                        ->afterStateUpdated(fn (Forms\Set $set) => $set('allocations', [])),
                    Forms\Components\TextInput::make('amount')->numeric()->minValue(0.01)->required()->prefix('KES')->live(onBlur: true),
                    Forms\Components\DatePicker::make('payment_date')->default(today())->required()->native(false)->displayFormat('d M Y'),
                    Forms\Components\Select::make('method')->options(collect(config('vecna.payment_methods'))->map(fn ($m) => $m['label']))->default('bank')->required(),
                    Forms\Components\Select::make('account_id')->label('Pay from account')
                        ->helperText('Leave empty to use the default account for the method.')
                        ->options(fn () => Account::query()->cashAccounts()->orderBy('code')->pluck('name', 'id')),
                    Forms\Components\TextInput::make('reference')->label('Reference (M-Pesa code, cheque no.)')->maxLength(100),
                    Forms\Components\Placeholder::make('owed')->label('Currently owed to supplier')
                        ->content(fn (Get $get) => ($s = Supplier::query()->find($get('supplier_id'))) ? Money::format($s->balance()) : '-'),
                ])->columns(3),

            Forms\Components\Section::make('Allocate to bills')
                ->description('Leave empty to settle the oldest due bills first. Any amount not allocated stays on the supplier account as an advance.')
                ->schema([
                    Forms\Components\Repeater::make('allocations')
                        ->hiddenLabel()
                        ->schema([
                            Forms\Components\Select::make('bill_id')->label('Bill')
                                ->options(fn (Get $get) => Bill::query()->open()->where('supplier_id', $get('../../supplier_id'))->orderBy('due_date')->get()
                                    ->mapWithKeys(fn (Bill $b) => [$b->id => "{$b->number} / {$b->supplier_invoice_number} - due {$b->due_date->format('d M Y')} - balance " . Money::format($b->balance_due)]))
                                ->required()
                                ->distinct()
                                ->columnSpan(3),
                            Forms\Components\TextInput::make('amount')->numeric()->minValue(0.01)->required()->columnSpan(1),
                        ])
                        ->columns(4)
                        ->defaultItems(0)
                        ->reorderable(false)
                        ->addActionLabel('Allocate to a bill')
                        ->visible(fn (Get $get) => filled($get('supplier_id'))),
                ])
                ->hiddenOn('view'),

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
                Tables\Columns\TextColumn::make('payment_date')->date('d M Y')->sortable(),
                Tables\Columns\TextColumn::make('method')->formatStateUsing(fn ($state) => config("vecna.payment_methods.{$state}.label", $state)),
                Tables\Columns\TextColumn::make('reference')->searchable()->placeholder('-'),
                Tables\Columns\TextColumn::make('amount')->formatStateUsing(fn ($state) => Money::format($state))->alignEnd()->sortable(),
                Tables\Columns\TextColumn::make('unallocated_amount')->label('Unallocated')->formatStateUsing(fn ($state) => (float) $state > 0 ? Money::format($state) : '-')->alignEnd(),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => BillPayment::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => BillPayment::STATUS_COLORS[$state] ?? 'gray'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(BillPayment::STATUSES),
                Tables\Filters\SelectFilter::make('method')->options(collect(config('vecna.payment_methods'))->map(fn ($m) => $m['label'])->all()),
                Tables\Filters\SelectFilter::make('supplier_id')->label('Supplier')->options(fn () => Supplier::query()->orderBy('name')->pluck('name', 'id'))->searchable(),
                PurchaseOrderResource::dateFilter('payment_date'),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\Action::make('remittance')->label('Remittance')->icon('heroicon-o-printer')->color('gray')
                    ->url(fn (BillPayment $record) => route('purchasing.payments.remittance', ['id' => $record->id]), shouldOpenInNewTab: true),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBillPayments::route('/'),
            'create' => Pages\CreateBillPayment::route('/create'),
            'view' => Pages\ViewBillPayment::route('/{record}'),
        ];
    }
}
