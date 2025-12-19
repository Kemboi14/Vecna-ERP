<?php

namespace Modules\Purchasing\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Modules\Purchasing\Models\Bill;

class BillResource extends Resource
{
    protected static ?string $model = Bill::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationGroup = 'Purchasing';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Bill Details')
                    ->schema([
                        Forms\Components\TextInput::make('number')
                            ->required()
                            ->default(fn () => 'B-' . date('Y') . '-' . str_pad(Bill::count() + 1, 4, '0', STR_PAD_LEFT))
                            ->disabled(),
                        Forms\Components\Select::make('purchase_order_id')
                            ->relationship('purchaseOrder', 'number')
                            ->searchable()
                            ->nullable(),
                        Forms\Components\Select::make('goods_received_id')
                            ->relationship('goodsReceived', 'number')
                            ->searchable()
                            ->nullable(),
                        Forms\Components\TextInput::make('supplier_name')
                            ->required(),
                        Forms\Components\TextInput::make('supplier_email')
                            ->email()
                            ->nullable(),
                        Forms\Components\TextInput::make('supplier_phone')
                            ->nullable(),
                        Forms\Components\Textarea::make('billing_address')
                            ->nullable(),
                        Forms\Components\Select::make('status')
                            ->options([
                                'draft' => 'Draft',
                                'sent' => 'Sent',
                                'paid' => 'Paid',
                            ])
                            ->required()
                            ->default('draft'),
                        Forms\Components\DatePicker::make('issued_at')
                            ->required()
                            ->default(now()),
                        Forms\Components\DatePicker::make('due_at')
                            ->required()
                            ->default(now()->addDays(30)),
                        Forms\Components\DatePicker::make('paid_at')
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
                        'paid' => 'green',
                    }),
                Tables\Columns\TextColumn::make('issued_at')
                    ->date()
                    ->sortable(),
                Tables\Columns\TextColumn::make('due_at')
                    ->date()
                    ->sortable(),
                Tables\Columns\TextColumn::make('balance')
                    ->money('KES')
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'draft' => 'Draft',
                        'sent' => 'Sent',
                        'paid' => 'Paid',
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
            'index' => \Modules\Purchasing\Filament\Resources\BillResource\Pages\ListBills::route('/'),
            'create' => \Modules\Purchasing\Filament\Resources\BillResource\Pages\CreateBill::route('/create'),
            'edit' => \Modules\Purchasing\Filament\Resources\BillResource\Pages\EditBill::route('/{record}/edit'),
        ];
    }
}
