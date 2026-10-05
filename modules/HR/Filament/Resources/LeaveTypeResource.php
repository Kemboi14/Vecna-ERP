<?php

namespace Modules\HR\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Modules\Core\Filament\Concerns\ChecksModuleAccess;
use Modules\HR\Exceptions\HRException;
use Modules\HR\Filament\Resources\LeaveTypeResource\Pages;
use Modules\HR\Models\Employee;
use Modules\HR\Models\LeaveType;

class LeaveTypeResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = LeaveType::class;
    protected static ?string $navigationIcon = 'heroicon-o-tag';
    protected static ?string $navigationGroup = 'HR & Payroll';
    protected static ?int $navigationSort = 22;

    protected static function module(): string
    {
        return 'hr';
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')->required()->maxLength(255),
            Forms\Components\TextInput::make('code')->required()->maxLength(30)->unique(ignoreRecord: true)
                ->helperText('Short identifier, e.g. annual, sick, study.'),
            Forms\Components\TextInput::make('days_per_year')->label('Days per year')->numeric()->minValue(0)->required(),
            Forms\Components\Select::make('basis')->options(LeaveType::BASES)->required()->default(LeaveType::BASIS_WORKING),
            Forms\Components\Toggle::make('accrues_monthly')->label('Accrues monthly')->live()
                ->helperText('Days are earned each month of service (annual leave: 1.75 days/month).'),
            Forms\Components\TextInput::make('monthly_accrual')->numeric()->minValue(0)
                ->visible(fn (Forms\Get $get) => (bool) $get('accrues_monthly'))
                ->helperText('Leave blank to use days per year / 12.'),
            Forms\Components\Toggle::make('allow_carry_forward')->label('Unused days carry forward')
                ->helperText('Capped by the setting hr.leave_carry_forward_max (default 5 days).'),
            Forms\Components\Toggle::make('is_paid')->label('Paid leave')->default(true),
            Forms\Components\Select::make('gender')->label('Only for')->options(Employee::GENDERS)->placeholder('All employees'),
            Forms\Components\Toggle::make('is_active')->label('Active')->default(true),
            Forms\Components\Textarea::make('description')->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('code')->badge()->color('gray'),
                Tables\Columns\TextColumn::make('days_per_year')->label('Days / year')->formatStateUsing(fn ($state) => rtrim(rtrim((string) $state, '0'), '.')),
                Tables\Columns\TextColumn::make('basis')->formatStateUsing(fn ($state) => ucfirst($state)),
                Tables\Columns\IconColumn::make('accrues_monthly')->boolean()->label('Accrues'),
                Tables\Columns\IconColumn::make('allow_carry_forward')->boolean()->label('Carry fwd'),
                Tables\Columns\IconColumn::make('is_paid')->boolean()->label('Paid'),
                Tables\Columns\IconColumn::make('is_active')->boolean()->label('Active'),
            ])
            ->defaultSort('name')
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()->action(function (LeaveType $record, Tables\Actions\DeleteAction $action) {
                    try {
                        $record->delete();
                        $action->success();
                    } catch (HRException $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();
                    }
                }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageLeaveTypes::route('/')];
    }
}
