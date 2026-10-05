<?php

namespace Modules\Inventory\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Modules\Core\Filament\Concerns\ChecksModuleAccess;
use Modules\Core\Support\Money;
use Modules\Core\Support\Plan;
use Modules\Inventory\Filament\Resources\LocationResource\Pages;
use Modules\Inventory\Models\Location;

class LocationResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = Location::class;

    protected static ?string $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?string $navigationGroup = 'Inventory';

    protected static ?int $navigationSort = 8;

    protected static ?string $navigationLabel = 'Branches & locations';

    protected static function module(): string
    {
        return 'inventory';
    }

    public static function canCreate(): bool
    {
        return parent::canCreate() && Plan::withinLimit('max_locations', Location::query()->count());
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')->required()->maxLength(255),
            Forms\Components\TextInput::make('code')->required()->maxLength(30)->unique(ignoreRecord: true)
                ->helperText('Short code printed on documents, e.g. NRB01.'),
            Forms\Components\Select::make('type')->options(Location::TYPES)->default('shop')->required(),
            Forms\Components\Select::make('parent_id')
                ->label('Belongs to branch')
                ->relationship('parent', 'name', fn ($query, ?Location $record) => $query->whereNull('parent_id')
                    ->when($record, fn ($q) => $q->whereKeyNot($record->id)))
                ->helperText('Leave empty for a branch. Shops and stores inside a branch share its reports.'),
            Forms\Components\TextInput::make('address')->maxLength(255),
            Forms\Components\TextInput::make('phone')->tel()->maxLength(30),
            Forms\Components\Toggle::make('is_active')->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('code')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('name')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('type')->badge()->formatStateUsing(fn ($state) => Location::TYPES[$state] ?? $state),
                Tables\Columns\TextColumn::make('parent.name')->label('Branch')->placeholder('— (branch)'),
                Tables\Columns\TextColumn::make('stock_value')->label('Stock value')->alignEnd()
                    ->state(fn (Location $record) => Money::format(app(\Modules\Inventory\Services\InventoryService::class)->valuation($record->id))),
                Tables\Columns\IconColumn::make('is_active')->boolean()->label('Active'),
            ])
            ->defaultSort('code')
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()
                    ->before(function (Location $record, Tables\Actions\DeleteAction $action) {
                        if ($record->movements()->exists() || $record->children()->exists()) {
                            Notification::make()->danger()->title('This location has history or sub-locations.')->body('Deactivate it instead.')->send();
                            $action->cancel();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLocations::route('/'),
            'create' => Pages\CreateLocation::route('/create'),
            'edit' => Pages\EditLocation::route('/{record}/edit'),
        ];
    }
}
