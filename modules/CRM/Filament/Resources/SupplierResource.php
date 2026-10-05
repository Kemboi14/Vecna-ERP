<?php

namespace Modules\CRM\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Modules\Core\Filament\Concerns\ChecksModuleAccess;
use Modules\Core\Support\Money;
use Modules\CRM\Filament\Resources\SupplierResource\Pages;
use Modules\CRM\Models\Supplier;

class SupplierResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = Supplier::class;

    protected static ?string $navigationIcon = 'heroicon-o-truck';

    protected static ?string $navigationGroup = 'Purchasing';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    protected static function module(): string
    {
        return 'purchasing';
    }

    /** Accountants recording expenses also need suppliers. */
    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->can('purchasing.view') || $user->can('finance.view') || $user->can('crm.view'));
    }

    public static function canCreate(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->can('purchasing.manage') || $user->can('finance.manage'));
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Supplier')->schema([
                Forms\Components\TextInput::make('name')->required()->maxLength(255)->columnSpan(2),
                Forms\Components\TextInput::make('kra_pin')->label('KRA PIN')->maxLength(11)
                    ->rules(CustomerResource::kraPinRule())
                    ->validationMessages(['regex' => 'A KRA PIN looks like P051234567X.'])
                    ->helperText('Needed to claim input VAT on their invoices.'),
                Forms\Components\TextInput::make('contact_person')->maxLength(255),
                Forms\Components\TextInput::make('phone')->tel()->maxLength(30),
                Forms\Components\TextInput::make('email')->email()->maxLength(255),
                Forms\Components\TextInput::make('address')->maxLength(255)->columnSpan(2),
                Forms\Components\TextInput::make('city')->maxLength(100),
                Forms\Components\TextInput::make('payment_terms_days')->label('Payment terms (days)')->numeric()->minValue(0)->maxValue(365)->default(30)->required(),
            ])->columns(3),
            Forms\Components\Section::make('Payment details')->schema([
                Forms\Components\TextInput::make('bank_name')->maxLength(100),
                Forms\Components\TextInput::make('bank_account_name')->maxLength(150),
                Forms\Components\TextInput::make('bank_account_number')->maxLength(50),
                Forms\Components\TextInput::make('mpesa_paybill')->label('M-Pesa paybill / till')->maxLength(20),
                Forms\Components\TextInput::make('mpesa_account')->label('M-Pesa account no.')->maxLength(50),
                Forms\Components\Toggle::make('is_active')->default(true)->inline(false),
                Forms\Components\Textarea::make('notes')->rows(2)->columnSpanFull(),
            ])->columns(3)->collapsible(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('code')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('name')->searchable()->sortable()->description(fn (Supplier $record) => $record->contact_person),
                Tables\Columns\TextColumn::make('phone')->searchable(),
                Tables\Columns\TextColumn::make('kra_pin')->label('KRA PIN')->searchable(),
                Tables\Columns\TextColumn::make('balance')->label('We owe')->alignEnd()
                    ->state(fn (Supplier $record) => $record->balance())
                    ->formatStateUsing(fn ($state) => Money::format($state))
                    ->color(fn ($state) => $state > 0 ? 'warning' : null),
                Tables\Columns\IconColumn::make('is_active')->boolean()->label('Active'),
            ])
            ->defaultSort('name')
            ->filters([
                Tables\Filters\TernaryFilter::make('is_active')->label('Active'),
                Tables\Filters\Filter::make('missing_pin')->label('Missing KRA PIN')->query(fn (Builder $q) => $q->whereNull('kra_pin')),
                Tables\Filters\TrashedFilter::make(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'code', 'phone', 'kra_pin'];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSuppliers::route('/'),
            'create' => Pages\CreateSupplier::route('/create'),
            'edit' => Pages\EditSupplier::route('/{record}/edit'),
        ];
    }
}
