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
use Modules\HR\Filament\Resources\JobTitleResource\Pages;
use Modules\HR\Models\JobTitle;

class JobTitleResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = JobTitle::class;
    protected static ?string $navigationIcon = 'heroicon-o-identification';
    protected static ?string $navigationGroup = 'HR & Payroll';
    protected static ?int $navigationSort = 21;

    protected static function module(): string
    {
        return 'hr';
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')->label('Job title')->required()->maxLength(255)->unique(ignoreRecord: true),
            Forms\Components\Select::make('department_id')->relationship('department', 'name')->searchable()->preload(),
            Forms\Components\Toggle::make('is_active')->label('Active')->default(true),
            Forms\Components\Textarea::make('description')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Job title')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('department.name')->sortable(),
                Tables\Columns\TextColumn::make('employees_count')->counts('employees')->label('Employees'),
                Tables\Columns\IconColumn::make('is_active')->boolean()->label('Active'),
            ])
            ->defaultSort('name')
            ->filters([Tables\Filters\SelectFilter::make('department')->relationship('department', 'name')])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()->action(function (JobTitle $record, Tables\Actions\DeleteAction $action) {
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
        return ['index' => Pages\ManageJobTitles::route('/')];
    }
}
