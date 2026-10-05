<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SubscriptionPlanResource\Pages;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Modules\Core\Models\SubscriptionPlan;

class SubscriptionPlanResource extends Resource
{
    protected static ?string $model = SubscriptionPlan::class;

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?string $navigationGroup = 'Billing';

    protected static ?string $navigationLabel = 'Plans';

    public static function form(Form $form): Form
    {
        $limits = [];

        foreach (config('vecna.plan_limits') as $key => $label) {
            $limits[] = Forms\Components\TextInput::make("features.limits.{$key}")->label($label)
                ->numeric()->integer()->minValue(-1)->default(-1)->required()->helperText('-1 = unlimited, 0 = not included');
        }

        return $form->schema([
            Forms\Components\Section::make('Plan')->schema([
                Forms\Components\TextInput::make('name')->required()->maxLength(100),
                Forms\Components\TextInput::make('slug')->required()->maxLength(50)->unique(ignoreRecord: true)->alphaDash(),
                Forms\Components\TextInput::make('price')->label('Monthly price (KES, VAT incl.)')->numeric()->minValue(0)->required(),
                Forms\Components\TextInput::make('yearly_price')->label('Yearly price (KES)')->numeric()->minValue(0),
                Forms\Components\TextInput::make('stripe_price_id')->label('Stripe price id')->maxLength(100),
                Forms\Components\TextInput::make('sort_order')->numeric()->default(0),
                Forms\Components\Toggle::make('is_featured')->label('Highlight on pricing page'),
                Forms\Components\Toggle::make('is_active')->default(true),
                Forms\Components\Textarea::make('description')->rows(2)->columnSpanFull(),
            ])->columns(4),
            Forms\Components\Section::make('Included modules')->schema([
                Forms\Components\CheckboxList::make('features.modules')->hiddenLabel()
                    ->options(config('vecna.modules'))->columns(4)->required(),
            ]),
            Forms\Components\Section::make('Limits')->schema($limits)->columns(3),
            Forms\Components\Section::make('Pricing page bullet points')->schema([
                Forms\Components\TagsInput::make('highlights')->hiddenLabel()->placeholder('Add a bullet point'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount('tenants'))
            ->reorderable('sort_order')
            ->defaultSort('sort_order')
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable(),
                Tables\Columns\TextColumn::make('price')->label('Monthly')->formatStateUsing(fn ($state) => 'KES ' . number_format((float) $state)),
                Tables\Columns\TextColumn::make('modules')->label('Modules')
                    ->state(fn (SubscriptionPlan $record) => count($record->modules()) . ' modules'),
                Tables\Columns\TextColumn::make('tenants_count')->label('Workspaces')->alignEnd(),
                Tables\Columns\IconColumn::make('is_featured')->boolean()->label('Featured'),
                Tables\Columns\IconColumn::make('is_active')->boolean()->label('Active'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()->before(function (SubscriptionPlan $record, Tables\Actions\DeleteAction $action) {
                    if ($record->tenants()->exists()) {
                        Notification::make()->danger()->title('Workspaces use this plan. Deactivate it instead.')->send();
                        $action->cancel();
                    }
                }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSubscriptionPlans::route('/'),
            'create' => Pages\CreateSubscriptionPlan::route('/create'),
            'edit' => Pages\EditSubscriptionPlan::route('/{record}/edit'),
        ];
    }
}
