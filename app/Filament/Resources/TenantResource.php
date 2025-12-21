<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TenantResource\Pages;
use App\Filament\Resources\TenantResource\RelationManagers;
use Modules\Core\Models\Tenant;
use App\Services\SaasBillingService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class TenantResource extends Resource
{
    protected static ?string $model = Tenant::class;

    protected static ?string $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?string $navigationLabel = 'Business Customers';

    protected static ?string $modelLabel = 'Business Customer';

    protected static ?string $pluralModelLabel = 'Business Customers';

    protected static ?string $navigationGroup = 'SaaS Management';

    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Business Information')
                    ->schema([
                        Forms\Components\TextInput::make('business_name')
                            ->required()
                            ->maxLength(255)
                            ->label('Business Name'),
                        
                        Forms\Components\Select::make('business_type')
                            ->required()
                            ->options([
                                'supermarket' => 'Supermarket',
                                'pharmacy' => 'Pharmacy',
                                'veterinary' => 'Veterinary Clinic',
                                'wholesale' => 'Wholesale Distributor',
                                'retail_store' => 'Retail Store',
                                'hardware' => 'Hardware Store',
                                'electronics' => 'Electronics Shop',
                                'clothing' => 'Clothing Store',
                                'restaurant' => 'Restaurant/Hotel',
                                'other' => 'Other',
                            ])
                            ->searchable()
                            ->label('Business Type'),
                        
                        Forms\Components\TextInput::make('business_registration_number')
                            ->maxLength(255)
                            ->label('Business Registration Number'),
                        
                        Forms\Components\TextInput::make('kra_pin')
                            ->label('KRA PIN')
                            ->maxLength(11)
                            ->placeholder('A000000000A'),
                    ])
                    ->columns(2),

                Forms\Components\Section::make('Owner Information')
                    ->schema([
                        Forms\Components\TextInput::make('owner_name')
                            ->required()
                            ->maxLength(255)
                            ->label('Owner Name'),
                        
                        Forms\Components\TextInput::make('owner_email')
                            ->email()
                            ->maxLength(255)
                            ->label('Owner Email'),
                        
                        Forms\Components\TextInput::make('owner_phone')
                            ->tel()
                            ->maxLength(20)
                            ->placeholder('0712345678')
                            ->label('Owner Phone'),
                    ])
                    ->columns(3),

                Forms\Components\Section::make('Subscription')
                    ->schema([
                        Forms\Components\Select::make('subscription_plan')
                            ->required()
                            ->options([
                                'trial' => 'Trial (14 days)',
                                'bronze' => 'Bronze - KES 2,999/month',
                                'silver' => 'Silver - KES 7,999/month',
                                'gold' => 'Gold - KES 19,999/month',
                            ])
                            ->default('trial')
                            ->label('Plan'),
                        
                        Forms\Components\Select::make('subscription_status')
                            ->options([
                                'trial' => 'Trial',
                                'active' => 'Active',
                                'suspended' => 'Suspended',
                                'cancelled' => 'Cancelled',
                            ])
                            ->default('trial')
                            ->label('Status'),
                    ])
                    ->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('business_name')
                    ->searchable()
                    ->sortable()
                    ->label('Business Name'),
                
                Tables\Columns\TextColumn::make('business_type')
                    ->badge()
                    ->searchable()
                    ->label('Type'),
                
                Tables\Columns\TextColumn::make('owner_name')
                    ->searchable()
                    ->label('Owner'),
                
                Tables\Columns\TextColumn::make('subscription_plan')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'trial' => 'info',
                        'bronze' => 'warning',
                        'silver' => 'gray',
                        'gold' => 'success',
                        default => 'gray',
                    })
                    ->label('Plan'),
                
                Tables\Columns\TextColumn::make('subscription_status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'trial' => 'info',
                        'active' => 'success',
                        'suspended' => 'danger',
                        'cancelled' => 'gray',
                        default => 'gray',
                    })
                    ->label('Status'),
                
                Tables\Columns\TextColumn::make('subscription_end_date')
                    ->date()
                    ->sortable()
                    ->label('Expires'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('subscription_plan')
                    ->options([
                        'trial' => 'Trial',
                        'bronze' => 'Bronze',
                        'silver' => 'Silver',
                        'gold' => 'Gold',
                    ]),
                
                Tables\Filters\SelectFilter::make('subscription_status')
                    ->options([
                        'trial' => 'Trial',
                        'active' => 'Active',
                        'suspended' => 'Suspended',
                    ]),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
                
                Tables\Actions\Action::make('suspend')
                    ->icon('heroicon-o-no-symbol')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->action(function (Tenant $record) {
                        $service = app(SaasBillingService::class);
                        $service->suspendTenant($record);
                    })
                    ->visible(fn (Tenant $record) => $record->subscription_status === 'active'),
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
            'view' => Pages\ViewTenant::route('/{record}'),
            'edit' => Pages\EditTenant::route('/{record}/edit'),
        ];
    }
}
