<?php

namespace Modules\Sales\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Filament\Concerns\ChecksModuleAccess;
use Modules\Core\Support\Money;
use Modules\CRM\Models\Customer;
use Modules\Finance\Models\Account;
use Modules\Sales\Filament\Resources\ReceiptResource\Pages;
use Modules\Sales\Filament\Support\DocumentForm;
use Modules\Sales\Filament\Support\DocumentTable;
use Modules\Sales\Models\Invoice;
use Modules\Sales\Models\Receipt;
use Modules\Sales\Services\PaymentService;

/**
 * Customer payments (receipts).
 */
class ReceiptResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = Receipt::class;

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationGroup = 'Sales';

    protected static ?string $navigationLabel = 'Customer Payments';

    protected static ?string $modelLabel = 'customer payment';

    protected static ?int $navigationSort = 50;

    protected static ?string $recordTitleAttribute = 'number';

    protected static function module(): string
    {
        return 'sales';
    }

    public static function canEdit(Model $record): bool
    {
        return false; // posted on save; corrections are made by voiding
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    /** @return array<int, string> open invoices of a customer for allocation selects */
    public static function openInvoiceOptions(mixed $customerId): array
    {
        $customer = filled($customerId) ? Customer::query()->find($customerId) : null;

        if (! $customer) {
            return [];
        }

        return app(PaymentService::class)->openInvoices($customer)
            ->mapWithKeys(fn (Invoice $i) => [$i->id => sprintf('%s · due %s · balance %s', $i->number, $i->due_date?->format('d M Y'), Money::format($i->balance_due))])
            ->all();
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Payment')
                ->schema([
                    Forms\Components\Select::make('customer_id')
                        ->label('Customer')
                        ->options(fn () => Customer::query()->active()->orderBy('name')->pluck('name', 'id'))
                        ->searchable()
                        ->required()
                        ->live()
                        ->helperText(fn (Get $get) => DocumentForm::customerHint($get('customer_id'))),
                    Forms\Components\TextInput::make('amount')->numeric()->required()->minValue(0.01)->prefix('KES'),
                    Forms\Components\DatePicker::make('receipt_date')->label('Date received')->required()->default(today())->maxDate(today())->native(false)->displayFormat('d M Y'),
                    Forms\Components\Select::make('method')
                        ->options(collect(config('vecna.payment_methods'))->map(fn ($m) => $m['label']))
                        ->default('mpesa')
                        ->required(),
                    Forms\Components\Select::make('account_id')
                        ->label('Deposit to')
                        ->options(fn () => Account::query()->cashAccounts()->active()->orderBy('code')->pluck('name', 'id'))
                        ->placeholder('Default account for the method'),
                    Forms\Components\TextInput::make('reference')->label('Reference (M-Pesa code, cheque no.)')->maxLength(100),
                    Forms\Components\Textarea::make('notes')->rows(2)->columnSpanFull(),
                ])
                ->columns(3),
            Forms\Components\Section::make('Apply to invoices')
                ->description('Leave empty to apply the payment to the oldest due invoices automatically. Anything not applied is kept as customer credit.')
                ->schema([
                    Forms\Components\Repeater::make('allocations')
                        ->hiddenLabel()
                        ->schema([
                            Forms\Components\Select::make('invoice_id')
                                ->label('Invoice')
                                ->options(fn (Get $get) => static::openInvoiceOptions($get('../../customer_id')))
                                ->required()
                                ->distinct()
                                ->columnSpan(3),
                            Forms\Components\TextInput::make('amount')->numeric()->required()->minValue(0.01)->prefix('KES'),
                        ])
                        ->columns(4)
                        ->defaultItems(0)
                        ->addActionLabel('Apply to an invoice'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('number')->searchable()->sortable()->weight('bold'),
                Tables\Columns\TextColumn::make('customer.name')->label('Customer')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('receipt_date')->label('Date')->date('d M Y')->sortable(),
                Tables\Columns\TextColumn::make('method')->formatStateUsing(fn ($state) => config("vecna.payment_methods.{$state}.label", $state)),
                Tables\Columns\TextColumn::make('reference')->searchable()->placeholder('-'),
                DocumentTable::money('amount', 'Amount'),
                DocumentTable::money('amount_unallocated', 'Unallocated'),
                DocumentTable::status(Receipt::class),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                DocumentTable::statusFilter(Receipt::class),
                Tables\Filters\SelectFilter::make('method')->options(collect(config('vecna.payment_methods'))->map(fn ($m) => $m['label'])),
                Tables\Filters\Filter::make('unallocated')->label('With unallocated credit')->toggle()
                    ->query(fn (Builder $q) => $q->where('status', Receipt::STATUS_POSTED)->where('amount_unallocated', '>', 0)),
                DocumentTable::dateFilter('receipt_date', 'Receipt date'),
            ])
            ->actions([Tables\Actions\ViewAction::make()]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make()
                ->schema([
                    Infolists\Components\TextEntry::make('number')->label('Receipt no.')->weight('bold'),
                    DocumentTable::statusEntry(Receipt::class),
                    Infolists\Components\TextEntry::make('customer.name')->label('Customer'),
                    Infolists\Components\TextEntry::make('receipt_date')->label('Date')->date('d M Y'),
                    Infolists\Components\TextEntry::make('method')->formatStateUsing(fn ($state) => config("vecna.payment_methods.{$state}.label", $state)),
                    Infolists\Components\TextEntry::make('reference')->placeholder('-'),
                    Infolists\Components\TextEntry::make('account.name')->label('Deposited to'),
                    Infolists\Components\TextEntry::make('creator.name')->label('Recorded by')->placeholder('-'),
                    DocumentTable::moneyEntry('amount', 'Amount')->weight('bold'),
                    DocumentTable::moneyEntry('amount_allocated', 'Applied to invoices'),
                    DocumentTable::moneyEntry('amount_unallocated', 'Customer credit'),
                    Infolists\Components\TextEntry::make('void_reason')->label('Void reason')->visible(fn (Receipt $record) => $record->isVoid()),
                    Infolists\Components\TextEntry::make('notes')->placeholder('-')->columnSpanFull(),
                ])
                ->columns(4),
            Infolists\Components\Section::make('Applied to')
                ->schema([
                    Infolists\Components\RepeatableEntry::make('allocations')
                        ->hiddenLabel()
                        ->schema([
                            Infolists\Components\TextEntry::make('invoice.number')->label('Invoice'),
                            Infolists\Components\TextEntry::make('allocation_date')->label('Date')->date('d M Y'),
                            DocumentTable::moneyEntry('amount', 'Amount'),
                            Infolists\Components\TextEntry::make('reversed_at')->label('Status')
                                ->state(fn ($record) => $record->reversed_at ? 'Reversed' : 'Active')->badge()
                                ->color(fn ($state) => $state === 'Active' ? 'success' : 'gray'),
                        ])
                        ->columns(4),
                ])
                ->visible(fn (Receipt $record) => $record->allocations()->exists()),
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['customer']);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListReceipts::route('/'),
            'create' => Pages\CreateReceipt::route('/create'),
            'view' => Pages\ViewReceipt::route('/{record}'),
        ];
    }
}
