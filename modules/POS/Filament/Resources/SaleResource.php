<?php

namespace Modules\POS\Filament\Resources;

use Filament\Forms;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Filament\Concerns\ChecksModuleAccess;
use Modules\Core\Support\Money;
use Modules\Finance\Exceptions\AccountingException;
use Modules\POS\Exceptions\PosException;
use Modules\POS\Filament\Resources\SaleResource\Pages;
use Modules\POS\Models\Sale;
use Modules\POS\Models\SalePayment;
use Modules\POS\Services\RefundService;
use Modules\POS\Services\VoidService;

class SaleResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = Sale::class;

    protected static ?string $navigationIcon = 'heroicon-o-receipt-percent';

    protected static ?string $navigationGroup = 'Point of Sale';

    protected static ?string $navigationLabel = 'POS Sales';

    protected static ?string $modelLabel = 'POS sale';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'number';

    protected static function module(): string
    {
        return 'pos';
    }

    public static function canCreate(): bool
    {
        return false; // sales are made at the terminal
    }

    public static function canEdit(Model $record): bool
    {
        return false; // completed sales are immutable
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function money(): \Closure
    {
        return fn ($state) => Money::format($state);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sold_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('number')->searchable()->sortable()->weight('bold'),
                Tables\Columns\TextColumn::make('sold_at')->label('Date')->dateTime('d M Y H:i')->sortable(),
                Tables\Columns\TextColumn::make('customer_name')->label('Customer')
                    ->default(Sale::WALK_IN)->searchable()->toggleable(),
                Tables\Columns\TextColumn::make('cashier.name')->label('Cashier')->toggleable(),
                Tables\Columns\TextColumn::make('register.name')->label('Till')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('vat_total')->label('VAT')->formatStateUsing(self::money())->alignEnd()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('total')->formatStateUsing(self::money())->alignEnd()->sortable(),
                Tables\Columns\TextColumn::make('refunded_total')->label('Refunded')->formatStateUsing(fn ($state) => (float) $state > 0 ? Money::format($state) : '—')->alignEnd()->toggleable(),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => Sale::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => Sale::STATUS_COLORS[$state] ?? 'gray'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(Sale::STATUSES),
                Tables\Filters\SelectFilter::make('register_id')->label('Till')->relationship('register', 'name'),
                Tables\Filters\SelectFilter::make('user_id')->label('Cashier')->relationship('cashier', 'name'),
                Tables\Filters\Filter::make('sold_at')
                    ->form([
                        Forms\Components\DatePicker::make('from')->native(false)->displayFormat('d M Y'),
                        Forms\Components\DatePicker::make('until')->native(false)->displayFormat('d M Y'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('sold_at', '>=', $d))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('sold_at', '<=', $d))),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                self::receiptAction(Tables\Actions\Action::class),
                self::voidAction(Tables\Actions\Action::class),
                self::refundAction(Tables\Actions\Action::class),
            ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make()->columns(4)->schema([
                Infolists\Components\TextEntry::make('number'),
                Infolists\Components\TextEntry::make('sold_at')->label('Date')->dateTime('d M Y H:i'),
                Infolists\Components\TextEntry::make('status')->badge()
                    ->formatStateUsing(fn ($state) => Sale::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => Sale::STATUS_COLORS[$state] ?? 'gray'),
                Infolists\Components\TextEntry::make('cashier.name')->label('Cashier'),
                Infolists\Components\TextEntry::make('customer_name')->label('Customer')->default(Sale::WALK_IN),
                Infolists\Components\TextEntry::make('customer_kra_pin')->label('Customer KRA PIN')->placeholder('—'),
                Infolists\Components\TextEntry::make('register.name')->label('Till'),
                Infolists\Components\TextEntry::make('shift.number')->label('Shift'),
                Infolists\Components\TextEntry::make('subtotal')->label('Net')->formatStateUsing(self::money()),
                Infolists\Components\TextEntry::make('vat_total')->label('VAT')->formatStateUsing(self::money()),
                Infolists\Components\TextEntry::make('discount_total')->label('Discounts')->formatStateUsing(self::money()),
                Infolists\Components\TextEntry::make('total')->formatStateUsing(self::money())->weight('bold'),
                Infolists\Components\TextEntry::make('amount_tendered')->label('Tendered')->formatStateUsing(self::money()),
                Infolists\Components\TextEntry::make('change_due')->label('Change')->formatStateUsing(self::money()),
                Infolists\Components\TextEntry::make('refunded_total')->label('Refunded')->formatStateUsing(self::money()),
                Infolists\Components\TextEntry::make('journalEntry.number')->label('Journal entry')->placeholder('—'),
                Infolists\Components\TextEntry::make('void_reason')->label('Void reason')->columnSpan(2)
                    ->visible(fn (Sale $record) => $record->isVoided()),
                Infolists\Components\TextEntry::make('voider.name')->label('Voided by')
                    ->visible(fn (Sale $record) => $record->isVoided()),
            ]),
            Infolists\Components\Section::make('Items')->schema([
                Infolists\Components\RepeatableEntry::make('items')->hiddenLabel()->columns(7)->schema([
                    Infolists\Components\TextEntry::make('description')->columnSpan(2),
                    Infolists\Components\TextEntry::make('quantity')->formatStateUsing(fn ($state) => rtrim(rtrim(number_format((float) $state, 3), '0'), '.')),
                    Infolists\Components\TextEntry::make('unit_price')->label('Price')->formatStateUsing(self::money()),
                    Infolists\Components\TextEntry::make('discount_percent')->label('Disc %')->formatStateUsing(fn ($state) => (float) $state . '%'),
                    Infolists\Components\TextEntry::make('total')->formatStateUsing(self::money()),
                    Infolists\Components\TextEntry::make('qty_refunded')->label('Returned')->formatStateUsing(fn ($state) => rtrim(rtrim(number_format((float) $state, 3), '0'), '.') ?: '0'),
                ]),
            ]),
            Infolists\Components\Section::make('Payments')->schema([
                Infolists\Components\RepeatableEntry::make('payments')->hiddenLabel()->columns(4)->schema([
                    Infolists\Components\TextEntry::make('method')->formatStateUsing(fn ($state) => SalePayment::METHODS[$state] ?? $state),
                    Infolists\Components\TextEntry::make('reference')->placeholder('—'),
                    Infolists\Components\TextEntry::make('amount')->formatStateUsing(self::money()),
                    Infolists\Components\TextEntry::make('status')->badge(),
                ]),
            ]),
            Infolists\Components\Section::make('Refunds')
                ->visible(fn (Sale $record) => $record->refunds()->exists())
                ->schema([
                    Infolists\Components\RepeatableEntry::make('refunds')->hiddenLabel()->columns(5)->schema([
                        Infolists\Components\TextEntry::make('number'),
                        Infolists\Components\TextEntry::make('refunded_at')->label('Date')->dateTime('d M Y H:i'),
                        Infolists\Components\TextEntry::make('method')->formatStateUsing(fn ($state) => SalePayment::METHODS[$state] ?? $state),
                        Infolists\Components\TextEntry::make('total')->formatStateUsing(self::money()),
                        Infolists\Components\TextEntry::make('reason'),
                    ]),
                ]),
        ]);
    }

    /**
     * @template T of \Filament\Actions\Action|\Filament\Tables\Actions\Action
     * @param class-string<T> $class
     */
    public static function receiptAction(string $class)
    {
        return $class::make('receipt')
            ->label('Receipt')
            ->icon('heroicon-o-printer')
            ->color('gray')
            ->url(fn (Sale $record) => route('pos.receipt', ['sale' => $record->id, 'print' => 1]))
            ->openUrlInNewTab();
    }

    public static function voidAction(string $class)
    {
        return $class::make('void')
            ->label('Void')
            ->icon('heroicon-o-no-symbol')
            ->color('danger')
            ->visible(fn (Sale $record) => $record->canBeVoided() && auth()->user()?->can('pos.void'))
            ->requiresConfirmation()
            ->modalDescription('Voiding reverses the sale in the ledger, VAT register and stock. Return the customer\'s money before confirming.')
            ->form([
                Forms\Components\TextInput::make('reason')->required()->minLength(3)->maxLength(255),
            ])
            ->action(function (Sale $record, array $data) {
                try {
                    app(VoidService::class)->void($record, $data['reason']);
                    Notification::make()->success()->title("Sale {$record->number} voided")->send();
                } catch (PosException|AccountingException $e) {
                    Notification::make()->danger()->title('Could not void the sale')->body($e->getMessage())->send();
                }
            });
    }

    public static function refundAction(string $class)
    {
        return $class::make('refund')
            ->label('Refund')
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('warning')
            ->visible(fn (Sale $record) => $record->canBeRefunded() && auth()->user()?->can('pos.void'))
            ->modalHeading(fn (Sale $record) => "Return items on {$record->number}")
            ->form(fn (Sale $record) => [
                Forms\Components\Section::make('Quantities to return')->columns(2)->schema(
                    $record->items->filter(fn ($item) => $item->refundableQuantity() > 0)->map(fn ($item) => Forms\Components\TextInput::make("quantities.{$item->id}")
                        ->label($item->description)
                        ->helperText('Up to ' . rtrim(rtrim(number_format($item->refundableQuantity(), 3), '0'), '.') . ' at ' . Money::format((float) $item->total / max((float) $item->quantity, 0.001)) . ' each')
                        ->numeric()
                        ->minValue(0)
                        ->maxValue($item->refundableQuantity())
                        ->default(0))->values()->all(),
                ),
                Forms\Components\Select::make('method')->label('Refund paid by')->required()->default('cash')
                    ->options(SalePayment::METHODS),
                Forms\Components\TextInput::make('reference')->label('Reference (M-Pesa reversal / card)')->maxLength(100),
                Forms\Components\TextInput::make('reason')->required()->minLength(3)->maxLength(255),
            ])
            ->action(function (Sale $record, array $data) {
                try {
                    $refund = app(RefundService::class)->refund($record, $data['quantities'] ?? [], $data['method'], $data['reason'], $data['reference'] ?? null);
                    Notification::make()->success()->title("Refund {$refund->number} recorded")->body(Money::format($refund->total) . ' paid back')->send();
                } catch (PosException|AccountingException $e) {
                    Notification::make()->danger()->title('Could not record the refund')->body($e->getMessage())->send();
                }
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSales::route('/'),
            'view' => Pages\ViewSale::route('/{record}'),
        ];
    }
}
