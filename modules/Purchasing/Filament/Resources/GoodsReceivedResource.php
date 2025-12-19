<?php

namespace Modules\Purchasing\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Modules\Purchasing\Models\GoodsReceived;

class GoodsReceivedResource extends Resource
{
    protected static ?string $model = GoodsReceived::class;

    protected static ?string $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected static ?string $navigationGroup = 'Purchasing';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Goods Received Details')
                    ->schema([
                        Forms\Components\TextInput::make('number')
                            ->required()
                            ->default(fn () => 'GR-' . date('Y') . '-' . str_pad(GoodsReceived::count() + 1, 4, '0', STR_PAD_LEFT))
                            ->disabled(),
                        Forms\Components\Select::make('purchase_order_id')
                            ->relationship('purchaseOrder', 'number')
                            ->searchable()
                            ->required(),
                        Forms\Components\TextInput::make('supplier_name')
                            ->required(),
                        Forms\Components\DatePicker::make('received_date')
                            ->required()
                            ->default(now()),
                        Forms\Components\TextInput::make('received_by')
                            ->required(),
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
                Tables\Columns\TextColumn::make('purchaseOrder.number')
                    ->label('Purchase Order')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('supplier_name')
                    ->searchable(),
                Tables\Columns\TextColumn::make('received_date')
                    ->date()
                    ->sortable(),
                Tables\Columns\TextColumn::make('received_by')
                    ->searchable(),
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
            'index' => \Modules\Purchasing\Filament\Resources\GoodsReceivedResource\Pages\ListGoodsReceived::route('/'),
            'create' => \Modules\Purchasing\Filament\Resources\GoodsReceivedResource\Pages\CreateGoodsReceived::route('/create'),
            'edit' => \Modules\Purchasing\Filament\Resources\GoodsReceivedResource\Pages\EditGoodsReceived::route('/{record}/edit'),
        ];
    }
}
