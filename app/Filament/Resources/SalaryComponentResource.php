<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SalaryComponentResource\Pages;
use Modules\HR\Models\SalaryComponent;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Support\Enums\Alignment;

class SalaryComponentResource extends Resource
{
    protected static ?string $model = SalaryComponent::class;

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';
    
    protected static ?string $navigationLabel = 'Salary Components';
    
    protected static ?string $navigationGroup = 'HR Management';
    
    protected static ?int $navigationSort = 3;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Select::make('employee_id')
                    ->label('Employee')
                    ->relationship('employee', 'first_name')
                    ->required()
                    ->searchable()
                    ->preload(),
                
                Forms\Components\TextInput::make('name')
                    ->label('Component Name')
                    ->required()
                    ->placeholder('e.g., Basic Salary, Housing Allowance, Transport')
                    ->maxLength(255),
                
                Forms\Components\Select::make('type')
                    ->label('Type')
                    ->options([
                        'earning' => 'Earning',
                        'deduction' => 'Deduction',
                    ])
                    ->required()
                    ->default('earning'),
                
                Forms\Components\TextInput::make('amount')
                    ->label('Amount (KES)')
                    ->numeric()
                    ->required()
                    ->prefix('KES')
                    ->step(0.01),
                
                Forms\Components\Toggle::make('is_taxable')
                    ->label('Taxable')
                    ->helperText('Include in PAYE calculation')
                    ->default(true),
                
                Forms\Components\Toggle::make('is_recurring')
                    ->label('Recurring')
                    ->helperText('Include in monthly payroll')
                    ->default(true),
                
                Forms\Components\Toggle::make('is_active')
                    ->label('Active')
                    ->helperText('Enable this component')
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('employee.first_name')
                    ->label('Employee')
                    ->searchable()
                    ->sortable()
                    ->formatStateUsing(fn ($record) => $record->employee->first_name . ' ' . $record->employee->last_name),
                
                Tables\Columns\TextColumn::make('employee.employee_number')
                    ->label('Employee #')
                    ->searchable()
                    ->sortable(),
                
                Tables\Columns\TextColumn::make('name')
                    ->label('Component')
                    ->searchable()
                    ->sortable(),
                
                Tables\Columns\BadgeColumn::make('type')
                    ->label('Type')
                    ->colors([
                        'success' => 'earning',
                        'danger' => 'deduction',
                    ])
                    ->formatStateUsing(fn ($state) => ucfirst($state))
                    ->sortable(),
                
                Tables\Columns\TextColumn::make('amount')
                    ->label('Amount')
                    ->money('KES')
                    ->sortable()
                    ->alignment(Alignment::End),
                
                Tables\Columns\IconColumn::make('is_taxable')
                    ->label('Taxable')
                    ->boolean()
                    ->sortable()
                    ->alignment(Alignment::Center),
                
                Tables\Columns\IconColumn::make('is_recurring')
                    ->label('Recurring')
                    ->boolean()
                    ->sortable()
                    ->alignment(Alignment::Center),
                
                Tables\Columns\IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean()
                    ->sortable()
                    ->alignment(Alignment::Center),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('type')
                    ->options([
                        'earning' => 'Earning',
                        'deduction' => 'Deduction',
                    ]),
                
                Tables\Filters\SelectFilter::make('employee_id')
                    ->label('Employee')
                    ->relationship('employee', 'first_name')
                    ->searchable()
                    ->preload(),
                
                Tables\Filters\TernaryFilter::make('is_active')
                    ->label('Active')
                    ->placeholder('All components')
                    ->trueLabel('Active only')
                    ->falseLabel('Inactive only'),
                
                Tables\Filters\TernaryFilter::make('is_recurring')
                    ->label('Recurring')
                    ->placeholder('All components')
                    ->trueLabel('Recurring only')
                    ->falseLabel('One-time only'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('activate')
                        ->label('Activate')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->action(fn ($records) => $records->each->update(['is_active' => true]))
                        ->deselectRecordsAfterCompletion(),
                    
                    Tables\Actions\BulkAction::make('deactivate')
                        ->label('Deactivate')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->action(fn ($records) => $records->each->update(['is_active' => false]))
                        ->deselectRecordsAfterCompletion(),
                    
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageSalaryComponents::route('/'),
        ];
    }
}
