<?php

namespace Modules\HR\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Modules\Core\Filament\Concerns\ChecksModuleAccess;
use Modules\Core\Support\Money;
use Modules\HR\Filament\Resources\EmployeeResource\Pages;
use Modules\HR\Filament\Resources\EmployeeResource\RelationManagers;
use Modules\HR\Models\Employee;
use Modules\Inventory\Models\Location;

class EmployeeResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = Employee::class;
    protected static ?string $navigationIcon = 'heroicon-o-user-group';
    protected static ?string $navigationGroup = 'HR & Payroll';
    protected static ?int $navigationSort = 10;
    protected static ?string $recordTitleAttribute = 'last_name';

    protected static function module(): string
    {
        return 'hr';
    }

    /** Salary and bank details are restricted to payroll processors. */
    public static function canSeePay(): bool
    {
        return (bool) auth()->user()?->can('payroll.process');
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Personal details')->columns(3)->schema([
                Forms\Components\TextInput::make('employee_number')->label('Payroll number')
                    ->disabled()->dehydrated(false)->placeholder('Assigned on save (EMP-…)'),
                Forms\Components\TextInput::make('first_name')->required()->maxLength(100),
                Forms\Components\TextInput::make('middle_name')->maxLength(100),
                Forms\Components\TextInput::make('last_name')->required()->maxLength(100),
                Forms\Components\TextInput::make('national_id')->label('National ID / Passport no.')->maxLength(30)->unique(ignoreRecord: true),
                Forms\Components\Select::make('gender')->options(Employee::GENDERS),
                Forms\Components\DatePicker::make('date_of_birth')->native(false)->displayFormat('d M Y')->maxDate(now()->subYears(13)),
                Forms\Components\TextInput::make('phone')->tel()->maxLength(30),
                Forms\Components\TextInput::make('email')->email()->maxLength(255),
                Forms\Components\Textarea::make('address')->rows(2)->columnSpan(3),
                Forms\Components\TextInput::make('emergency_contact_name')->maxLength(255),
                Forms\Components\TextInput::make('emergency_contact_phone')->tel()->maxLength(30),
            ]),

            Forms\Components\Section::make('Employment')->columns(3)->schema([
                Forms\Components\DatePicker::make('hire_date')->required()->native(false)->displayFormat('d M Y')->default(today()),
                Forms\Components\Select::make('employment_type')->options(Employee::EMPLOYMENT_TYPES)->required()->default('permanent'),
                Forms\Components\Select::make('status')->options(collect(Employee::STATUSES)->except(Employee::STATUS_TERMINATED)->all())
                    ->default(Employee::STATUS_ACTIVE)->required()
                    ->disabled(fn (?Employee $record) => $record?->status === Employee::STATUS_TERMINATED)
                    ->helperText('Use the Terminate action to end employment.'),
                Forms\Components\Select::make('department_id')->relationship('department', 'name', fn (Builder $query) => $query->where('is_active', true))->searchable()->preload(),
                Forms\Components\Select::make('job_title_id')->label('Job title')->relationship('jobTitle', 'name', fn (Builder $query) => $query->where('is_active', true))->searchable()->preload(),
                Forms\Components\Select::make('branch_id')->label('Branch')
                    ->options(fn () => Location::query()->whereNull('parent_id')->where('is_active', true)->pluck('name', 'id')),
                Forms\Components\Select::make('manager_id')->label('Reports to')
                    ->relationship('manager', 'last_name', fn (Builder $query, ?Employee $record) => $query->active()->when($record, fn ($q) => $q->whereKeyNot($record->id)))
                    ->getOptionLabelFromRecordUsing(fn (Employee $record) => $record->label)
                    ->searchable(['first_name', 'last_name', 'employee_number']),
                Forms\Components\Select::make('user_id')->label('System user (self-service)')
                    ->relationship('user', 'name')->searchable()->preload()
                    ->helperText('Lets the employee download their own payslips.'),
                Forms\Components\Placeholder::make('termination')
                    ->visible(fn (?Employee $record) => $record?->termination_date !== null)
                    ->content(fn (?Employee $record) => $record?->termination_date?->format('d M Y') . ' — ' . (Employee::TERMINATION_REASONS[$record?->termination_reason] ?? $record?->termination_reason)),
            ]),

            Forms\Components\Section::make('Pay')->columns(3)->visible(fn () => static::canSeePay())->schema([
                Forms\Components\TextInput::make('basic_salary')->label('Basic salary (monthly)')->prefix('KES')->numeric()->minValue(0)->required(),
                Forms\Components\Select::make('pay_frequency')->options(['monthly' => 'Monthly'])->default('monthly')->required(),
                Forms\Components\Select::make('payment_method')->options(Employee::PAYMENT_METHODS)->default('bank')->required()->live(),
                Forms\Components\TextInput::make('bank_name')->visible(fn (Forms\Get $get) => $get('payment_method') === 'bank')->required(fn (Forms\Get $get) => $get('payment_method') === 'bank'),
                Forms\Components\TextInput::make('bank_branch')->visible(fn (Forms\Get $get) => $get('payment_method') === 'bank'),
                Forms\Components\TextInput::make('bank_code')->label('Bank/branch code')->visible(fn (Forms\Get $get) => $get('payment_method') === 'bank'),
                Forms\Components\TextInput::make('bank_account_number')->visible(fn (Forms\Get $get) => $get('payment_method') === 'bank')->required(fn (Forms\Get $get) => $get('payment_method') === 'bank'),
                Forms\Components\TextInput::make('bank_account_name')->visible(fn (Forms\Get $get) => $get('payment_method') === 'bank'),
                Forms\Components\TextInput::make('mpesa_phone')->label('M-Pesa phone')->tel()
                    ->visible(fn (Forms\Get $get) => $get('payment_method') === 'mpesa')->required(fn (Forms\Get $get) => $get('payment_method') === 'mpesa')
                    ->regex('/^(\+?254|0)?[17]\d{8}$/')->validationMessages(['regex' => 'Enter a Kenyan mobile number, e.g. 0712345678.']),
            ]),

            Forms\Components\Section::make('Tax and statutory')->columns(3)->visible(fn () => static::canSeePay())->schema([
                Forms\Components\TextInput::make('kra_pin')->label('KRA PIN')->maxLength(11)->unique(ignoreRecord: true)
                    ->regex('/^[AP]\d{9}[A-Za-z]$/')->validationMessages(['regex' => 'A KRA PIN looks like A123456789B.']),
                Forms\Components\TextInput::make('nssf_number')->label('NSSF number')->maxLength(30),
                Forms\Components\TextInput::make('shif_number')->label('SHA / SHIF number')->maxLength(30),
                Forms\Components\Toggle::make('is_resident')->label('Kenyan tax resident')->default(true)
                    ->helperText('Non-residents pay a flat 30% with no reliefs.'),
                Forms\Components\Toggle::make('has_disability_exemption')->label('Disability tax exemption')->live()
                    ->helperText('First KES 150,000 per month exempt (KRA exemption certificate).'),
                Forms\Components\TextInput::make('disability_certificate_number')->label('Exemption certificate no.')
                    ->visible(fn (Forms\Get $get) => (bool) $get('has_disability_exemption'))->required(fn (Forms\Get $get) => (bool) $get('has_disability_exemption')),
                Forms\Components\TextInput::make('helb_monthly_deduction')->label('HELB monthly deduction')->prefix('KES')->numeric()->minValue(0)->default(0),
                Forms\Components\TextInput::make('pension_contribution')->label('Pension contribution (employee)')->prefix('KES')->numeric()->minValue(0)->default(0)
                    ->helperText('Registered scheme; tax-deductible up to the statutory cap.'),
                Forms\Components\TextInput::make('insurance_premium')->label('Insurance premiums (monthly)')->prefix('KES')->numeric()->minValue(0)->default(0)
                    ->helperText('Life/health/education policies: 15% insurance relief, max KES 5,000.'),
            ]),

            Forms\Components\Textarea::make('notes')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('employee_number')->label('No.')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('full_name')->label('Name')
                    ->searchable(['first_name', 'middle_name', 'last_name'])->sortable(['last_name']),
                Tables\Columns\TextColumn::make('jobTitle.name')->label('Job title')->toggleable(),
                Tables\Columns\TextColumn::make('department.name')->sortable()->toggleable(),
                Tables\Columns\TextColumn::make('branch.name')->label('Branch')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('employment_type')->formatStateUsing(fn ($state) => Employee::EMPLOYMENT_TYPES[$state] ?? $state)->toggleable(),
                Tables\Columns\TextColumn::make('hire_date')->date('d M Y')->sortable(),
                Tables\Columns\TextColumn::make('basic_salary')->label('Basic salary')->alignEnd()
                    ->formatStateUsing(fn ($state) => Money::format($state))->visible(fn () => static::canSeePay())->sortable(),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => Employee::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        Employee::STATUS_ACTIVE => 'success',
                        Employee::STATUS_ON_LEAVE => 'info',
                        Employee::STATUS_SUSPENDED => 'warning',
                        default => 'gray',
                    }),
            ])
            ->defaultSort('employee_number', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(Employee::STATUSES)->default(Employee::STATUS_ACTIVE),
                Tables\Filters\SelectFilter::make('department')->relationship('department', 'name'),
                Tables\Filters\SelectFilter::make('employment_type')->options(Employee::EMPLOYMENT_TYPES),
            ])
            ->actions([Tables\Actions\EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\AllowancesRelationManager::class,
            RelationManagers\DeductionsRelationManager::class,
            RelationManagers\LeaveBalancesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmployees::route('/'),
            'create' => Pages\CreateEmployee::route('/create'),
            'edit' => Pages\EditEmployee::route('/{record}/edit'),
        ];
    }
}
