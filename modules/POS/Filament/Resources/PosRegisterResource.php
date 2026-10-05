<?php

namespace Modules\POS\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Filament\Concerns\ChecksModuleAccess;
use Modules\Inventory\Models\Location;
use Modules\POS\Filament\Resources\PosRegisterResource\Pages;
use Modules\POS\Models\PosRegister;

class PosRegisterResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = PosRegister::class;

    protected static ?string $navigationIcon = 'heroicon-o-computer-desktop';

    protected static ?string $navigationGroup = 'Point of Sale';

    protected static ?string $navigationLabel = 'Registers';

    protected static ?string $modelLabel = 'register';

    protected static ?int $navigationSort = 4;

    protected static function module(): string
    {
        return 'pos';
    }

    public static function canDelete(Model $record): bool
    {
        return parent::canDelete($record) && ! $record->shifts()->exists();
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make()->columns(2)->schema([
                Forms\Components\TextInput::make('name')->required()->maxLength(100)->placeholder('Till 1'),
                Forms\Components\TextInput::make('code')->required()->maxLength(20)->unique(ignoreRecord: true)
                    ->helperText('Short code, e.g. T1'),
                Forms\Components\Select::make('location_id')->label('Sells stock from')->required()
                    ->options(fn () => Location::query()->active()->orderBy('name')->get()->pluck('label', 'id'))
                    ->searchable()
                    ->disabled(fn (?PosRegister $record) => $record?->openShift()->exists())
                    ->helperText('Stock sold on this till is issued from this location.'),
                Forms\Components\Toggle::make('is_active')->label('Active')->default(true)->inline(false),
                Forms\Components\Textarea::make('notes')->columnSpanFull()->rows(2),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('code')->searchable(),
                Tables\Columns\TextColumn::make('location.name')->label('Location'),
                Tables\Columns\TextColumn::make('openShift.cashier.name')->label('Open shift')->placeholder('Closed'),
                Tables\Columns\IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPosRegisters::route('/'),
            'create' => Pages\CreatePosRegister::route('/create'),
            'edit' => Pages\EditPosRegister::route('/{record}/edit'),
        ];
    }
}
