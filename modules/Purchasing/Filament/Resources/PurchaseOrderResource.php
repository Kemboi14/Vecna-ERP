<?php

namespace Modules\Purchasing\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Modules\Purchasing\Models\PurchaseOrder;

class PurchaseOrderResource extends Resource
{
    protected static ?string $model = PurchaseOrder::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-arrow-down';

    protected static ?string $navigationGroup = 'Purchasing';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Purchase Order Details')
                    ->schema([
                        Forms\Components\TextInput::make('number')
                            ->required()
                            ->default(fn () => 'PO-' . date('Y') . '-' . str_pad(PurchaseOrder::count() + 1, 4, '0', STR_PAD_LEFT))
                            ->disabled(),
                        Forms\Components\TextInput::make('supplier_name')
                            ->required(),
                        Forms\Components\TextInput::make('supplier_email')
                            ->email()
                            ->nullable(),
                        Forms\Components\TextInput::make('supplier_phone')
                            ->nullable(),
                        Forms\Components\Textarea::make('billing_address')
                            ->nullable(),
                        Forms\Components\Textarea::make('shipping_address')
                            ->nullable(),
                        Forms\Components\Select::make('status')
                            ->options([
                                'draft' => 'Draft',
                                'sent' => 'Sent',
                                'partially_received' => 'Partially Received',
                                'fully_received' => 'Fully Received',
                                'cancelled' => 'Cancelled',
                            ])
                            ->required()
                            ->default('draft'),
                        Forms\Components\DatePicker::make('order_date')
                            ->required()
                            ->default(now()),
                        Forms\Components\DatePicker::make('expected_delivery_date')
                            ->nullable(),
                        Forms\Components\Textarea::make('notes')
                            ->nullable(),
                    ])
                    ->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('number')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('supplier_name')
                    ->searchable(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'draft' => 'gray',
                        'sent' => 'blue',
                        'partially_received' => 'warning',
                        'fully_received' => 'green',
                        'cancelled' => 'red',
                    }),
                Tables\Columns\TextColumn::make('order_date')
                    ->date()
                    ->sortable(),
                Tables\Columns\TextColumn::make('expected_delivery_date')
                    ->date()
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'draft' => 'Draft',
                        'sent' => 'Sent',
                        'partially_received' => 'Partially Received',
                        'fully_received' => 'Fully Received',
                        'cancelled' => 'Cancelled',
                    ]),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => \Modules\Purchasing\Filament\Resources\PurchaseOrderResource\Pages\ListPurchaseOrders::route('/'),
            'create' => \Modules\Purchasing\Filament\Resources\PurchaseOrderResource\Pages\CreatePurchaseOrder::route('/create'),
            'edit' => \Modules\Purchasing\Filament\Resources\PurchaseOrderResource\Pages\EditPurchaseOrder::route('/{record}/edit'),
        ];
    }
}
