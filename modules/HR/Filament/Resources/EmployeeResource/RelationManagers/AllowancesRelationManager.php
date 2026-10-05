<?php

namespace Modules\HR\Filament\Resources\EmployeeResource\RelationManagers;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Support\Money;

class AllowancesRelationManager extends RelationManager
{
    protected static string $relationship = 'allowances';
    protected static ?string $title = 'Recurring allowances';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) auth()->user()?->can('payroll.process');
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')->required()->maxLength(255)->placeholder('House allowance'),
            Forms\Components\TextInput::make('amount')->label('Monthly amount')->prefix('KES')->numeric()->minValue(0.01)->required(),
            Forms\Components\Toggle::make('is_taxable')->label('Taxable (included in PAYE, NSSF, SHIF and Housing Levy)')->default(true),
            Forms\Components\Toggle::make('is_active')->label('Active')->default(true),
            Forms\Components\DatePicker::make('effective_from')->native(false)->displayFormat('d M Y'),
            Forms\Components\DatePicker::make('effective_to')->native(false)->displayFormat('d M Y')->afterOrEqual('effective_from'),
            Forms\Components\TextInput::make('notes')->maxLength(255)->columnSpanFull(),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name'),
                Tables\Columns\TextColumn::make('amount')->alignEnd()->formatStateUsing(fn ($state) => Money::format($state)),
                Tables\Columns\IconColumn::make('is_taxable')->boolean()->label('Taxable'),
                Tables\Columns\TextColumn::make('effective_from')->date('d M Y')->placeholder('—'),
                Tables\Columns\TextColumn::make('effective_to')->date('d M Y')->placeholder('—'),
                Tables\Columns\IconColumn::make('is_active')->boolean()->label('Active'),
            ])
            ->headerActions([Tables\Actions\CreateAction::make()])
            ->actions([Tables\Actions\EditAction::make(), Tables\Actions\DeleteAction::make()]);
    }
}
