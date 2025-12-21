<?php

namespace Modules\HR\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Modules\HR\Models\Employee;
use Modules\HR\Models\Department;
use Modules\HR\Filament\Resources\EmployeeResource\Pages;

class EmployeeResource extends Resource
{
    protected static ?string $model = Employee::class;

    protected static ?string $navigationIcon = 'heroicon-o-user-group';
    protected static ?string $navigationGroup = 'HR Management';
    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Personal Information')
                    ->schema([
                        Forms\Components\TextInput::make('employee_number')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(255)
                            ->default(fn() => 'EMP-' . str_pad(Employee::count() + 1, 5, '0', STR_PAD_LEFT)),
                        Forms\Components\TextInput::make('first_name')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('middle_name')
                            ->maxLength(255),
                        Forms\Components\TextInput::make('last_name')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('email')
                            ->email()
                            ->unique(ignoreRecord: true)
                            ->maxLength(255),
                        Forms\Components\TextInput::make('phone')
                            ->tel()
                            ->maxLength(255),
                        Forms\Components\DatePicker::make('date_of_birth')
                            ->maxDate(now()->subYears(18)),
                        Forms\Components\Select::make('gender')
                            ->options([
                                'Male' => 'Male',
                                'Female' => 'Female',
                                'Other' => 'Other',
                            ]),
                        Forms\Components\TextInput::make('national_id')
                            ->maxLength(255),
                    ])->columns(2),

                Forms\Components\Section::make('Employment Details')
                    ->schema([
                        Forms\Components\Select::make('department_id')
                            ->relationship('department', 'name')
                            ->searchable()
                            ->preload()
                            ->createOptionForm([
                                Forms\Components\TextInput::make('name')
                                    ->required(),
                                Forms\Components\TextInput::make('code')
                                    ->required(),
                            ]),
                        Forms\Components\Select::make('role_id')
                            ->relationship('role', 'name', fn ($query) => $query->withoutGlobalScope('Illuminate\Database\Eloquent\SoftDeletingScope'))
                            ->searchable()
                            ->preload(),
                        Forms\Components\DatePicker::make('hire_date')
                            ->required()
                            ->default(now()),
                        Forms\Components\Select::make('employment_status')
                            ->options([
                                'Active' => 'Active',
                                'On Leave' => 'On Leave',
                                'Suspended' => 'Suspended',
                                'Terminated' => 'Terminated',
                            ])
                            ->default('Active')
                            ->required(),
                        Forms\Components\Select::make('employment_type')
                            ->options([
                                'Full-time' => 'Full-time',
                                'Part-time' => 'Part-time',
                                'Contract' => 'Contract',
                                'Intern' => 'Intern',
                            ])
                            ->default('Full-time')
                            ->required(),
                        Forms\Components\Select::make('manager_id')
                            ->relationship('manager', 'first_name')
                            ->searchable()
                            ->preload()
                            ->getOptionLabelFromRecordUsing(fn($record) => "{$record->first_name} {$record->last_name}"),
                    ])->columns(2),

                Forms\Components\Section::make('Salary & Allowances')
                    ->schema([
                        Forms\Components\TextInput::make('basic_salary')
                            ->numeric()
                            ->prefix('KES')
                            ->required(),
                        Forms\Components\TextInput::make('housing_allowance')
                            ->numeric()
                            ->prefix('KES')
                            ->default(0),
                        Forms\Components\TextInput::make('transport_allowance')
                            ->numeric()
                            ->prefix('KES')
                            ->default(0),
                        Forms\Components\TextInput::make('medical_allowance')
                            ->numeric()
                            ->prefix('KES')
                            ->default(0),
                        Forms\Components\TextInput::make('other_allowances')
                            ->numeric()
                            ->prefix('KES')
                            ->default(0),
                    ])->columns(3),

                Forms\Components\Section::make('Statutory Information')
                    ->schema([
                        Forms\Components\TextInput::make('tax_pin')
                            ->label('KRA PIN')
                            ->maxLength(255),
                        Forms\Components\TextInput::make('nhif_number')
                            ->label('NHIF Number')
                            ->maxLength(255),
                        Forms\Components\TextInput::make('nssf_number')
                            ->label('NSSF Number')
                            ->maxLength(255),
                    ])->columns(3),

                Forms\Components\Section::make('Bank Details')
                    ->schema([
                        Forms\Components\TextInput::make('bank_name')
                            ->maxLength(255),
                        Forms\Components\TextInput::make('bank_account_number')
                            ->maxLength(255),
                        Forms\Components\TextInput::make('bank_branch')
                            ->maxLength(255),
                    ])->columns(3),

                Forms\Components\Section::make('Emergency Contact')
                    ->schema([
                        Forms\Components\TextInput::make('emergency_contact_name')
                            ->maxLength(255),
                        Forms\Components\TextInput::make('emergency_contact_phone')
                            ->tel()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('emergency_contact_relationship')
                            ->maxLength(255),
                    ])->columns(3),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('employee_number')
                    ->searchable()
                    ->sortable()
                    ->copyable(),
                Tables\Columns\TextColumn::make('full_name')
                    ->label('Name')
                    ->searchable(['first_name', 'last_name'])
                    ->sortable()
                    ->getStateUsing(fn($record) => "{$record->first_name} {$record->last_name}"),
                Tables\Columns\TextColumn::make('email')
                    ->searchable()
                    ->copyable()
                    ->icon('heroicon-m-envelope'),
                Tables\Columns\TextColumn::make('phone')
                    ->searchable()
                    ->icon('heroicon-m-phone'),
                Tables\Columns\TextColumn::make('department.name')
                    ->sortable()
                    ->badge()
                    ->color('info'),
                Tables\Columns\TextColumn::make('employment_status')
                    ->badge()
                    ->color(fn(string $state): string => match ($state) {
                        'Active' => 'success',
                        'On Leave' => 'warning',
                        'Suspended' => 'danger',
                        'Terminated' => 'gray',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('basic_salary')
                    ->money('KES')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('hire_date')
                    ->date()
                    ->sortable(),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('department')
                    ->relationship('department', 'name'),
                Tables\Filters\SelectFilter::make('employment_status')
                    ->options([
                        'Active' => 'Active',
                        'On Leave' => 'On Leave',
                        'Suspended' => 'Suspended',
                        'Terminated' => 'Terminated',
                    ]),
                Tables\Filters\SelectFilter::make('employment_type')
                    ->options([
                        'Full-time' => 'Full-time',
                        'Part-time' => 'Part-time',
                        'Contract' => 'Contract',
                        'Intern' => 'Intern',
                    ]),
                Tables\Filters\Filter::make('hired_this_year')
                    ->query(fn($query) => $query->whereYear('hire_date', now()->year)),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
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
            'index' => Pages\ListEmployees::route('/'),
            'create' => Pages\CreateEmployee::route('/create'),
            'view' => Pages\ViewEmployee::route('/{record}'),
            'edit' => Pages\EditEmployee::route('/{record}/edit'),
        ];
    }

    public static function getNavigationBadge(): ?string
    {
        try {
            return static::getModel()::where('employment_status', 'Active')->count();
        } catch (\Exception $e) {
            return null;
        }
    }
}
