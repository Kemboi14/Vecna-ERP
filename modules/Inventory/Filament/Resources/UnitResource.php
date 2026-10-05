<?php

namespace Modules\Inventory\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Modules\Core\Filament\Concerns\ChecksModuleAccess;
use Modules\Inventory\Filament\Resources\UnitResource\Pages;
use Modules\Inventory\Models\Unit;

class UnitResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = Unit::class;

    protected static ?string $navigationIcon = 'heroicon-o-scale';

    protected static ?string $navigationGroup = 'Inventory';

    protected static ?int $navigationSort = 7;

    protected static ?string $navigationLabel = 'Units of measure';

    protected static function module(): string
    {
        return 'inventory';
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')->required()->maxLength(50),
            Forms\Components\TextInput::make('short_name')->label('Abbreviation')->required()->maxLength(20)->unique(ignoreRecord: true),
            Forms\Components\Toggle::make('allow_decimal')->label('Allow fractional quantities (e.g. 1.5 kg)'),
        ])->columns(3);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount('products'))
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('short_name')->label('Abbreviation'),
                Tables\Columns\IconColumn::make('allow_decimal')->boolean()->label('Fractions'),
                Tables\Columns\TextColumn::make('products_count')->label('Products')->alignEnd(),
            ])
            ->defaultSort('name')
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()
                    ->before(function (Unit $record, Tables\Actions\DeleteAction $action) {
                        if ($record->products()->exists()) {
                            Notification::make()->danger()->title('This unit is used by products.')->send();
                            $action->cancel();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUnits::route('/'),
            'create' => Pages\CreateUnit::route('/create'),
            'edit' => Pages\EditUnit::route('/{record}/edit'),
        ];
    }
}
