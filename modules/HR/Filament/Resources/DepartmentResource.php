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
use Modules\HR\Filament\Resources\DepartmentResource\Pages;
use Modules\HR\Models\Department;

class DepartmentResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = Department::class;
    protected static ?string $navigationIcon = 'heroicon-o-building-office-2';
    protected static ?string $navigationGroup = 'HR & Payroll';
    protected static ?int $navigationSort = 20;

    protected static function module(): string
    {
        return 'hr';
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')->required()->maxLength(255)->unique(ignoreRecord: true),
            Forms\Components\TextInput::make('code')->maxLength(20)->unique(ignoreRecord: true),
            Forms\Components\Select::make('head_employee_id')->label('Head of department')
                ->relationship('head', 'last_name')
                ->getOptionLabelFromRecordUsing(fn ($record) => $record->label)
                ->searchable(['first_name', 'last_name', 'employee_number'])->preload(),
            Forms\Components\Toggle::make('is_active')->label('Active')->default(true),
            Forms\Components\Textarea::make('description')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('code')->searchable(),
                Tables\Columns\TextColumn::make('head.full_name')->label('Head'),
                Tables\Columns\TextColumn::make('employees_count')->counts('employees')->label('Employees'),
                Tables\Columns\IconColumn::make('is_active')->boolean()->label('Active'),
            ])
            ->defaultSort('name')
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()->action(function (Department $record, Tables\Actions\DeleteAction $action) {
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
        return ['index' => Pages\ManageDepartments::route('/')];
    }
}
