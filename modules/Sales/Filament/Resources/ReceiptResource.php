<?php

namespace Modules\Sales\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Modules\Sales\Models\Receipt;

class ReceiptResource extends Resource
{
    protected static ?string $model = Receipt::class;

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationGroup = 'Sales';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Receipt Details')
                    ->schema([
                        Forms\Components\TextInput::make('number')
                            ->required()
                            ->default(fn () => 'R-' . date('Y') . '-' . str_pad(Receipt::count() + 1, 4, '0', STR_PAD_LEFT))
                            ->disabled(),
                        Forms\Components\Select::make('invoice_id')
                            ->relationship('invoice', 'number')
                            ->searchable()
                            ->required(),
                        Forms\Components\TextInput::make('customer_name')
                            ->required(),
                        Forms\Components\TextInput::make('customer_email')
                            ->email()
                            ->nullable(),
                        Forms\Components\TextInput::make('customer_phone')
                            ->nullable(),
                        Forms\Components\Select::make('payment_method')
                            ->options([
                                'cash' => 'Cash',
                                'mpesa' => 'M-Pesa',
                                'bank' => 'Bank Transfer',
                            ])
                            ->required()
                            ->default('cash'),
                        Forms\Components\TextInput::make('amount')
                            ->numeric()
                            ->required(),
                        Forms\Components\DatePicker::make('received_at')
                            ->required()
                            ->default(now()),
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
                Tables\Columns\TextColumn::make('invoice.number')
                    ->label('Invoice')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('customer_name')
                    ->searchable(),
                Tables\Columns\TextColumn::make('payment_method')
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'cash' => 'gray',
                        'mpesa' => 'green',
                        'bank' => 'blue',
                    }),
                Tables\Columns\TextColumn::make('amount')
                    ->money('KES')
                    ->sortable(),
                Tables\Columns\TextColumn::make('received_at')
                    ->date()
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('payment_method')
                    ->options([
                        'cash' => 'Cash',
                        'mpesa' => 'M-Pesa',
                        'bank' => 'Bank Transfer',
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
            'index' => \Modules\Sales\Filament\Resources\ReceiptResource\Pages\ListReceipts::route('/'),
            'create' => \Modules\Sales\Filament\Resources\ReceiptResource\Pages\CreateReceipt::route('/create'),
            'edit' => \Modules\Sales\Filament\Resources\ReceiptResource\Pages\EditReceipt::route('/{record}/edit'),
        ];
    }
}
