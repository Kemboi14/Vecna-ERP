<?php

namespace Modules\POS\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Modules\POS\Models\Sale;
use Modules\POS\Filament\Resources\SaleResource\Pages;
use Illuminate\Database\Eloquent\Builder;

class SaleResource extends Resource
{
    protected static ?string $model = Sale::class;

    protected static ?string $navigationIcon = 'heroicon-o-receipt-percent';

    protected static ?string $navigationLabel = 'POS Sales';

    protected static ?string $navigationGroup = 'POS';

    protected static ?int $navigationSort = 2;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Sale Information')
                    ->schema([
                        Forms\Components\TextInput::make('invoice_no')
                            ->label('Invoice Number')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(255),
                        
                        Forms\Components\Select::make('location_id')
                            ->relationship('location', 'name')
                            ->required()
                            ->searchable()
                            ->preload(),

                        Forms\Components\Select::make('customer_id')
                            ->relationship('customer', 'company_name')
                            ->searchable()
                            ->preload()
                            ->nullable(),

                        Forms\Components\Select::make('payment_method')
                            ->options([
                                'cash' => 'Cash',
                                'mpesa' => 'M-Pesa',
                                'card' => 'Card',
                                'bank_transfer' => 'Bank Transfer',
                            ])
                            ->required(),

                        Forms\Components\Select::make('payment_status')
                            ->options([
                                'paid' => 'Paid',
                                'partial' => 'Partial',
                                'due' => 'Due',
                                'refunded' => 'Refunded',
                            ])
                            ->required()
                            ->default('paid'),
                    ])->columns(2),

                Forms\Components\Section::make('Amounts')
                    ->schema([
                        Forms\Components\TextInput::make('total_amount')
                            ->numeric()
                            ->prefix('KES')
                            ->required()
                            ->minValue(0)
                            ->step(0.01),

                        Forms\Components\TextInput::make('discount_amount')
                            ->numeric()
                            ->prefix('KES')
                            ->default(0)
                            ->minValue(0)
                            ->step(0.01),

                        Forms\Components\TextInput::make('tax_amount')
                            ->numeric()
                            ->prefix('KES')
                            ->default(0)
                            ->minValue(0)
                            ->step(0.01),

                        Forms\Components\TextInput::make('payable_amount')
                            ->numeric()
                            ->prefix('KES')
                            ->required()
                            ->minValue(0)
                            ->step(0.01),
                    ])->columns(2),

                Forms\Components\Section::make('Additional Information')
                    ->schema([
                        Forms\Components\Textarea::make('notes')
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('invoice_no')
                    ->label('Invoice #')
                    ->searchable()
                    ->sortable()
                    ->copyable()
                    ->icon('heroicon-o-document-text')
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Date/Time')
                    ->dateTime('M d, Y H:i')
                    ->sortable()
                    ->icon('heroicon-o-calendar'),

                Tables\Columns\TextColumn::make('customer.company_name')
                    ->label('Customer')
                    ->searchable()
                    ->sortable()
                    ->default('Walk-in')
                    ->icon('heroicon-o-user')
                    ->formatStateUsing(fn ($state, $record) => $state ?? $record->customer?->contact_person ?? 'Walk-in'),

                Tables\Columns\TextColumn::make('location.name')
                    ->label('Location')
                    ->searchable()
                    ->sortable()
                    ->icon('heroicon-o-map-pin')
                    ->toggleable(),

                Tables\Columns\TextColumn::make('items_count')
                    ->label('Items')
                    ->counts('items')
                    ->icon('heroicon-o-shopping-cart')
                    ->alignCenter(),

                Tables\Columns\TextColumn::make('payment_method')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'cash' => 'success',
                        'mpesa' => 'info',
                        'card' => 'warning',
                        default => 'gray',
                    })
                    ->icon(fn (string $state): string => match ($state) {
                        'cash' => 'heroicon-o-banknotes',
                        'mpesa' => 'heroicon-o-device-phone-mobile',
                        'card' => 'heroicon-o-credit-card',
                        default => 'heroicon-o-currency-dollar',
                    }),

                Tables\Columns\TextColumn::make('payment_status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'paid' => 'success',
                        'partial' => 'warning',
                        'due' => 'danger',
                        'refunded' => 'gray',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('payable_amount')
                    ->label('Total')
                    ->money('KES')
                    ->sortable()
                    ->weight('bold')
                    ->color('success'),

                Tables\Columns\TextColumn::make('user.name')
                    ->label('Cashier')
                    ->searchable()
                    ->sortable()
                    ->icon('heroicon-o-user-circle')
                    ->toggleable(),
                
                Tables\Columns\TextColumn::make('shift.user.name')
                    ->label('Shift')
                    ->searchable()
                    ->sortable()
                    ->icon('heroicon-o-clock')
                    ->toggleable()
                    ->default('—'),
                
                Tables\Columns\BadgeColumn::make('sale_type')
                    ->label('Type')
                    ->colors([
                        'success' => 'sale',
                        'danger' => 'refund',
                    ])
                    ->formatStateUsing(fn ($state) => ucfirst($state ?? 'sale'))
                    ->toggleable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('payment_method')
                    ->options([
                        'cash' => 'Cash',
                        'mpesa' => 'M-Pesa',
                        'card' => 'Card',
                        'bank_transfer' => 'Bank Transfer',
                    ]),

                Tables\Filters\SelectFilter::make('payment_status')
                    ->options([
                        'paid' => 'Paid',
                        'partial' => 'Partial',
                        'due' => 'Due',
                        'refunded' => 'Refunded',
                    ]),

                Tables\Filters\SelectFilter::make('location')
                    ->relationship('location', 'name'),

                Tables\Filters\SelectFilter::make('customer')
                    ->relationship('customer', 'company_name'),

                Tables\Filters\Filter::make('created_at')
                    ->form([
                        Forms\Components\DatePicker::make('created_from')
                            ->label('From Date'),
                        Forms\Components\DatePicker::make('created_until')
                            ->label('Until Date'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['created_from'],
                                fn (Builder $query, $date): Builder => $query->whereDate('created_at', '>=', $date),
                            )
                            ->when(
                                $data['created_until'],
                                fn (Builder $query, $date): Builder => $query->whereDate('created_at', '<=', $date),
                            );
                    }),

                Tables\Filters\Filter::make('today')
                    ->query(fn (Builder $query): Builder => $query->whereDate('created_at', today()))
                    ->toggle(),

                Tables\Filters\Filter::make('this_week')
                    ->query(fn (Builder $query): Builder => $query->whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()]))
                    ->toggle(),

                Tables\Filters\Filter::make('this_month')
                    ->query(fn (Builder $query): Builder => $query->whereMonth('created_at', now()->month))
                    ->toggle(),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                
                Tables\Actions\Action::make('print_receipt')
                    ->label('Print')
                    ->icon('heroicon-o-printer')
                    ->color('success')
                    ->url(fn (Sale $record): string => route('pos.receipt', $record))
                    ->openUrlInNewTab(),

                Tables\Actions\Action::make('refund')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (Sale $record): bool => $record->sale_type !== 'refund' && $record->payment_status === 'paid')
                    ->form([
                        Forms\Components\Textarea::make('refund_reason')
                            ->label('Reason for Refund')
                            ->required()
                            ->rows(3)
                            ->placeholder('e.g., Product defect, customer request, wrong item'),
                        
                        Forms\Components\Repeater::make('items')
                            ->label('Items to Refund')
                            ->schema([
                                Forms\Components\Select::make('product_id')
                                    ->label('Product')
                                    ->disabled()
                                    ->dehydrated(false),
                                
                                Forms\Components\TextInput::make('quantity')
                                    ->label('Quantity to Refund')
                                    ->numeric()
                                    ->required()
                                    ->minValue(1),
                            ])
                            ->default(fn (Sale $record) => $record->items->map(fn ($item) => [
                                'product_id' => $item->product->name,
                                'quantity' => $item->quantity,
                                'max_quantity' => $item->quantity,
                            ])->toArray())
                            ->columns(2),
                    ])
                    ->action(function (Sale $record, array $data) {
                        $service = new \Modules\POS\Services\SalesService();
                        
                        $refundItems = collect($data['items'])->map(function ($item, $index) use ($record) {
                            $originalItem = $record->items[$index];
                            return [
                                'product_id' => $originalItem->product_id,
                                'quantity' => $item['quantity'],
                                'price' => $originalItem->price,
                            ];
                        })->toArray();
                        
                        $service->processRefund($record, $refundItems, $data['refund_reason']);
                    })
                    ->successNotificationTitle('Refund processed successfully'),

                Tables\Actions\DeleteAction::make()
                    ->visible(fn (Sale $record): bool => auth()->user()->hasRole('Super Admin')),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make()
                        ->visible(fn (): bool => auth()->user()->hasRole('Super Admin')),
                    
                    Tables\Actions\BulkAction::make('export')
                        ->label('Export Selected')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->action(function ($records) {
                            // Export logic here
                        }),
                ]),
            ])
            ->emptyStateActions([
                Tables\Actions\Action::make('create_sale')
                    ->label('Go to POS Terminal')
                    ->url(fn (): string => route('filament.app.pages.pos'))
                    ->icon('heroicon-o-shopping-cart'),
            ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Infolists\Components\Section::make('Sale Details')
                    ->schema([
                        Infolists\Components\TextEntry::make('invoice_no')
                            ->label('Invoice Number')
                            ->copyable()
                            ->icon('heroicon-o-document-text'),
                        
                        Infolists\Components\TextEntry::make('created_at')
                            ->label('Date & Time')
                            ->dateTime('l, F j, Y \a\t h:i A'),

                        Infolists\Components\TextEntry::make('customer.company_name')
                            ->label('Customer')
                            ->default('Walk-in Customer')
                            ->icon('heroicon-o-user')
                            ->formatStateUsing(fn ($state, $record) => $state ?? $record->customer?->contact_person ?? 'Walk-in'),

                        Infolists\Components\TextEntry::make('location.name')
                            ->label('Location')
                            ->icon('heroicon-o-map-pin'),

                        Infolists\Components\TextEntry::make('user.name')
                            ->label('Cashier')
                            ->icon('heroicon-o-user-circle'),

                        Infolists\Components\TextEntry::make('payment_method')
                            ->badge()
                            ->label('Payment Method'),

                        Infolists\Components\TextEntry::make('payment_status')
                            ->badge()
                            ->label('Status'),
                    ])->columns(2),

                Infolists\Components\Section::make('Items Sold')
                    ->schema([
                        Infolists\Components\RepeatableEntry::make('items')
                            ->schema([
                                Infolists\Components\TextEntry::make('product.name')
                                    ->label('Product'),
                                Infolists\Components\TextEntry::make('quantity')
                                    ->label('Qty'),
                                Infolists\Components\TextEntry::make('unit_price')
                                    ->money('KES')
                                    ->label('Unit Price'),
                                Infolists\Components\TextEntry::make('subtotal')
                                    ->money('KES')
                                    ->label('Subtotal'),
                            ])
                            ->columns(4),
                    ]),

                Infolists\Components\Section::make('Payment Summary')
                    ->schema([
                        Infolists\Components\TextEntry::make('total_amount')
                            ->money('KES')
                            ->label('Subtotal'),

                        Infolists\Components\TextEntry::make('discount_amount')
                            ->money('KES')
                            ->label('Discount')
                            ->color('danger'),

                        Infolists\Components\TextEntry::make('tax_amount')
                            ->money('KES')
                            ->label('Tax (16%)'),

                        Infolists\Components\TextEntry::make('payable_amount')
                            ->money('KES')
                            ->label('Total Paid')
                            ->weight('bold')
                            ->size('lg')
                            ->color('success'),
                    ])->columns(4),

                Infolists\Components\Section::make('Additional Information')
                    ->schema([
                        Infolists\Components\TextEntry::make('notes')
                            ->default('No notes')
                            ->columnSpanFull(),
                    ])
                    ->collapsible(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSales::route('/'),
            'view' => Pages\ViewSale::route('/{record}'),
        ];
    }

    public static function getNavigationBadge(): ?string
    {
        try {
            return static::getModel()::whereDate('created_at', today())->count();
        } catch (\Exception $e) {
            return null;
        }
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'success';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Sales today';
    }
}
