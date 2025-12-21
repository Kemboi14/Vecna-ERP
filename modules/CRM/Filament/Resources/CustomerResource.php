<?php

namespace Modules\CRM\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Modules\CRM\Models\Customer;
use Modules\CRM\Filament\Resources\CustomerResource\Pages;

class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static ?string $navigationIcon = 'heroicon-o-building-office';
    protected static ?string $navigationGroup = 'CRM';
    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Company Information')
                    ->schema([
                        Forms\Components\TextInput::make('customer_code')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->default(fn() => 'CUS-' . str_pad(Customer::count() + 1, 5, '0', STR_PAD_LEFT)),
                        Forms\Components\TextInput::make('company_name')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('contact_person')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('email')
                            ->email()
                            ->required()
                            ->unique(ignoreRecord: true),
                        Forms\Components\TextInput::make('phone')
                            ->tel()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('mobile')
                            ->tel()
                            ->maxLength(255),
                    ])->columns(2),

                Forms\Components\Section::make('Address Details')
                    ->schema([
                        Forms\Components\Textarea::make('address')
                            ->maxLength(500)
                            ->rows(2),
                        Forms\Components\TextInput::make('city')
                            ->maxLength(255),
                        Forms\Components\TextInput::make('postal_code')
                            ->maxLength(255),
                        Forms\Components\TextInput::make('country')
                            ->default('Kenya')
                            ->maxLength(255),
                    ])->columns(2),

                Forms\Components\Section::make('Business Details')
                    ->schema([
                        Forms\Components\TextInput::make('industry')
                            ->maxLength(255),
                        Forms\Components\Select::make('customer_type')
                            ->options([
                                'Individual' => 'Individual',
                                'Corporate' => 'Corporate',
                                'Government' => 'Government',
                                'NGO' => 'NGO',
                            ])
                            ->default('Corporate')
                            ->required(),
                        Forms\Components\Select::make('status')
                            ->options([
                                'Active' => 'Active',
                                'Inactive' => 'Inactive',
                                'Suspended' => 'Suspended',
                            ])
                            ->default('Active')
                            ->required(),
                        Forms\Components\TextInput::make('credit_limit')
                            ->numeric()
                            ->prefix('KES')
                            ->default(0),
                        Forms\Components\DatePicker::make('last_contact_date'),
                        Forms\Components\Select::make('assigned_to')
                            ->relationship('assignedTo', 'name')
                            ->searchable()
                            ->preload(),
                    ])->columns(2),

                Forms\Components\Section::make('Additional Information')
                    ->schema([
                        Forms\Components\Textarea::make('notes')
                            ->maxLength(1000)
                            ->rows(3),
                        Forms\Components\KeyValue::make('social_media')
                            ->keyLabel('Platform')
                            ->valueLabel('Handle'),
                        Forms\Components\KeyValue::make('custom_fields')
                            ->keyLabel('Field')
                            ->valueLabel('Value'),
                    ])->collapsed(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('customer_code')
                    ->searchable()
                    ->sortable()
                    ->copyable(),
                Tables\Columns\TextColumn::make('company_name')
                    ->searchable()
                    ->sortable()
                    ->description(fn($record) => $record->contact_person),
                Tables\Columns\TextColumn::make('email')
                    ->searchable()
                    ->copyable()
                    ->icon('heroicon-m-envelope')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('phone')
                    ->searchable()
                    ->icon('heroicon-m-phone')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('customer_type')
                    ->badge()
                    ->color(fn(string $state): string => match ($state) {
                        'Individual' => 'info',
                        'Corporate' => 'success',
                        'Government' => 'warning',
                        'NGO' => 'purple',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn(string $state): string => match ($state) {
                        'Active' => 'success',
                        'Inactive' => 'warning',
                        'Suspended' => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('credit_limit')
                    ->money('KES')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('assignedTo.name')
                    ->label('Assigned To')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('last_contact_date')
                    ->date()
                    ->sortable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('customer_type')
                    ->options([
                        'Individual' => 'Individual',
                        'Corporate' => 'Corporate',
                        'Government' => 'Government',
                        'NGO' => 'NGO',
                    ]),
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'Active' => 'Active',
                        'Inactive' => 'Inactive',
                        'Suspended' => 'Suspended',
                    ]),
                Tables\Filters\Filter::make('high_credit')
                    ->label('High Credit Limit (>500K)')
                    ->query(fn($query) => $query->where('credit_limit', '>', 500000)),
                Tables\Filters\Filter::make('recent_contact')
                    ->label('Contacted This Month')
                    ->query(fn($query) => $query->whereMonth('last_contact_date', now()->month)),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
                Tables\Actions\Action::make('contact')
                    ->icon('heroicon-m-phone')
                    ->color('success')
                    ->action(function ($record) {
                        $record->update(['last_contact_date' => now()]);
                    })
                    ->requiresConfirmation()
                    ->modalHeading('Mark as Contacted')
                    ->modalDescription('This will update the last contact date to today.'),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                    Tables\Actions\ExportBulkAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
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
            'index' => Pages\ListCustomers::route('/'),
            'create' => Pages\CreateCustomer::route('/create'),
            'view' => Pages\ViewCustomer::route('/{record}'),
            'edit' => Pages\EditCustomer::route('/{record}/edit'),
        ];
    }

    public static function getNavigationBadge(): ?string
    {
        try {
            return static::getModel()::where('status', 'Active')->count();
        } catch (\Exception $e) {
            return null;
        }
    }
}
