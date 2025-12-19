<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TenantResource\Pages;
use App\Filament\Resources\TenantResource\RelationManagers;
use Modules\Core\Models\Tenant;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class TenantResource extends Resource
{
    protected static ?string $navigationIcon = 'heroicon-o-building-office-2';
    protected static ?string $navigationGroup = 'SaaS Management';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Tenant Details')
                    ->schema([
                        Forms\Components\TextInput::make('id')
                            ->required()
                            ->disabled(fn($record) => $record !== null)
                            ->maxLength(255)
                            ->helperText('This will be the subdomain prefix (e.g., "acme" for acme.vecna.test).'),
                        Forms\Components\TextInput::make('name')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\Select::make('plan_id')
                            ->relationship('plan', 'name')
                            ->required(),
                        Forms\Components\Toggle::make('is_active')
                            ->required()
                            ->default(true),
                    ])->columns(2),

                Forms\Components\Section::make('Subscription')
                    ->schema([
                        Forms\Components\Select::make('subscription_status')
                            ->options([
                                'trialing' => 'Trialing',
                                'active' => 'Active',
                                'past_due' => 'Past Due',
                                'suspended' => 'Suspended',
                                'canceled' => 'Canceled',
                            ])
                            ->required()
                            ->default('active'),
                        Forms\Components\DateTimePicker::make('trial_ends_at'),
                        Forms\Components\DateTimePicker::make('current_period_ends_at'),
                        Forms\Components\DateTimePicker::make('grace_ends_at'),
                        Forms\Components\DateTimePicker::make('suspended_at'),
                    ])->columns(2)->visible(fn($record) => $record !== null),

                Forms\Components\Section::make('Domain Configuration')
                    ->schema([
                        Forms\Components\TextInput::make('domain')
                            ->required()
                            ->unique('domains', 'domain')
                            ->placeholder('tenant.vecna.test')
                            ->helperText('The full domain name for this tenant.'),
                    ])->visible(fn($record) => $record === null),

                Forms\Components\Section::make('Tenant Owner')
                    ->schema([
                        Forms\Components\TextInput::make('owner_name')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('owner_email')
                            ->required()
                            ->email()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('owner_password')
                            ->required()
                            ->password()
                            ->minLength(8)
                            ->maxLength(255),
                    ])->columns(2)->visible(fn($record) => $record === null),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('name')
                    ->searchable(),
                Tables\Columns\TextColumn::make('plan.name')
                    ->sortable(),
                Tables\Columns\TextColumn::make('subscription_status')
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'trialing' => 'gray',
                        'active' => 'success',
                        'past_due' => 'warning',
                        'suspended', 'canceled' => 'danger',
                        default => 'gray',
                    })
                    ->sortable(),
                Tables\Columns\IconColumn::make('is_active')
                    ->boolean(),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                //
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('mark_active')
                        ->label('Mark Active')
                        ->color('success')
                        ->action(function (Tenant $record): void {
                            $record->update([
                                'subscription_status' => 'active',
                                'grace_ends_at' => null,
                                'suspended_at' => null,
                            ]);
                        }),
                    Tables\Actions\Action::make('mark_past_due')
                        ->label('Mark Past Due (7d grace)')
                        ->color('warning')
                        ->action(function (Tenant $record): void {
                            $record->update([
                                'subscription_status' => 'past_due',
                                'grace_ends_at' => now()->addDays(7),
                                'suspended_at' => null,
                            ]);
                        }),
                    Tables\Actions\Action::make('mark_suspended')
                        ->label('Mark Suspended')
                        ->color('danger')
                        ->action(function (Tenant $record): void {
                            $record->update([
                                'subscription_status' => 'suspended',
                                'suspended_at' => now(),
                            ]);
                        }),
                    Tables\Actions\Action::make('mark_canceled')
                        ->label('Mark Canceled')
                        ->color('danger')
                        ->action(function (Tenant $record): void {
                            $record->update([
                                'subscription_status' => 'canceled',
                            ]);
                        }),
                ])->label('Subscription'),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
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
            'index' => Pages\ListTenants::route('/'),
            'create' => Pages\CreateTenant::route('/create'),
            'edit' => Pages\EditTenant::route('/{record}/edit'),
        ];
    }
}
