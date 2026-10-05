<?php

namespace Modules\Finance\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Filament\Concerns\ChecksModuleAccess;
use Modules\Finance\Filament\Resources\ExpenseCategoryResource\Pages;
use Modules\Finance\Models\Account;
use Modules\Finance\Models\ExpenseCategory;
use Modules\Finance\Services\VatCalculationService;

class ExpenseCategoryResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = ExpenseCategory::class;
    protected static ?string $navigationIcon = 'heroicon-o-tag';
    protected static ?string $navigationGroup = 'Accounting';
    protected static ?string $navigationLabel = 'Expense categories';
    protected static ?int $navigationSort = 21;

    protected static function module(): string
    {
        return 'finance';
    }

    public static function canDelete(Model $record): bool
    {
        return static::userCan(static::managePermission()) && ! $record->expenses()->exists();
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make()->columns(2)->schema([
                Forms\Components\TextInput::make('name')->required()->maxLength(255)->unique(ignoreRecord: true),
                Forms\Components\Select::make('account_id')->label('Default expense account')->required()->searchable()
                    ->options(fn () => Account::query()->postable()->where('type', 'expense')->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => $a->full_name])),
                Forms\Components\Select::make('default_tax_category')->label('Default VAT treatment')->options(VatCalculationService::categoryOptions())->default('exempt')->required()
                    ->helperText('Standard rated when suppliers normally charge 16% VAT (rent from VAT-registered landlords, fuel, repairs...).'),
                Forms\Components\Toggle::make('is_active')->label('Active')->default(true)->inline(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->paginated(false)
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('account.full_name')->label('Expense account'),
                Tables\Columns\TextColumn::make('default_tax_category')->label('VAT')->badge()
                    ->formatStateUsing(fn ($state) => VatCalculationService::categoryOptions()[$state] ?? $state),
                Tables\Columns\TextColumn::make('expenses_count')->counts('expenses')->label('Expenses'),
                Tables\Columns\IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->filters([Tables\Filters\TernaryFilter::make('is_active')->label('Active')])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListExpenseCategories::route('/'),
            'create' => Pages\CreateExpenseCategory::route('/create'),
            'edit' => Pages\EditExpenseCategory::route('/{record}/edit'),
        ];
    }
}
