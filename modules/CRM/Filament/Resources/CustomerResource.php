<?php

namespace Modules\CRM\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Modules\Core\Filament\Concerns\ChecksModuleAccess;
use Modules\Core\Support\Money;
use Modules\CRM\Filament\Resources\CustomerResource\Pages;
use Modules\CRM\Models\Customer;

class CustomerResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = Customer::class;

    protected static ?string $navigationIcon = 'heroicon-o-user-group';

    protected static ?string $navigationGroup = 'Customers & CRM';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    protected static function module(): string
    {
        return 'crm';
    }

    /** Sales and POS staff need to look customers up even without CRM rights. */
    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->can('crm.view') || $user->can('sales.view') || $user->can('pos.view'));
    }

    public static function canCreate(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->can('crm.manage') || $user->can('sales.manage') || $user->can('pos.manage'));
    }

    public static function kraPinRule(): array
    {
        // KRA PIN: letter (A individual / P non-individual), 9 digits, letter.
        return ['nullable', 'regex:/^[AP][0-9]{9}[A-Z]$/i'];
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Customer')->schema([
                Forms\Components\Select::make('type')->options(Customer::TYPES)->default('business')->required()->live(),
                Forms\Components\TextInput::make('name')->label(fn (Forms\Get $get) => $get('type') === 'individual' ? 'Full name' : 'Business name')
                    ->required()->maxLength(255)->columnSpan(2),
                Forms\Components\TextInput::make('contact_person')->maxLength(255)
                    ->visible(fn (Forms\Get $get) => $get('type') !== 'individual'),
                Forms\Components\TextInput::make('phone')->tel()->maxLength(30)->helperText('M-Pesa number, e.g. 0712 345 678'),
                Forms\Components\TextInput::make('email')->email()->maxLength(255),
                Forms\Components\TextInput::make('kra_pin')->label('KRA PIN')->maxLength(11)
                    ->rules(static::kraPinRule())
                    ->validationMessages(['regex' => 'A KRA PIN looks like P051234567X.'])
                    ->helperText('Printed on tax invoices; required for VAT-registered buyers.'),
            ])->columns(3),
            Forms\Components\Section::make('Address')->schema([
                Forms\Components\TextInput::make('address')->maxLength(255)->columnSpan(2),
                Forms\Components\TextInput::make('city')->maxLength(100),
                Forms\Components\TextInput::make('country')->default('Kenya')->maxLength(100),
            ])->columns(4)->collapsible(),
            Forms\Components\Section::make('Credit')->schema([
                Forms\Components\TextInput::make('credit_limit')->numeric()->minValue(0)->prefix('KES')
                    ->helperText('Leave blank for no limit. Invoices beyond the limit need approval.'),
                Forms\Components\TextInput::make('payment_terms_days')->label('Payment terms (days)')->numeric()->minValue(0)->maxValue(365)
                    ->placeholder(fn () => (string) app(\Modules\Core\Services\Settings::class)->get('sales.invoice_terms_days', 30))
                    ->helperText('Blank uses the company default.'),
                Forms\Components\Select::make('assigned_to')->label('Account manager')->relationship('assignee', 'name')->searchable()->preload(),
                Forms\Components\Toggle::make('is_active')->default(true)->inline(false),
                Forms\Components\Textarea::make('notes')->rows(2)->columnSpanFull(),
            ])->columns(4),
        ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make()->schema([
                Infolists\Components\TextEntry::make('code'),
                Infolists\Components\TextEntry::make('name'),
                Infolists\Components\TextEntry::make('type')->formatStateUsing(fn ($state) => Customer::TYPES[$state] ?? $state),
                Infolists\Components\TextEntry::make('kra_pin')->label('KRA PIN')->placeholder('—'),
                Infolists\Components\TextEntry::make('phone')->placeholder('—'),
                Infolists\Components\TextEntry::make('email')->placeholder('—'),
                Infolists\Components\TextEntry::make('contact_person')->placeholder('—'),
                Infolists\Components\TextEntry::make('address')->placeholder('—')
                    ->formatStateUsing(fn ($state, Customer $record) => trim("{$record->address}, {$record->city}", ', ')),
            ])->columns(4),
            Infolists\Components\Section::make('Account')->schema([
                Infolists\Components\TextEntry::make('balance')->label('Balance owed')
                    ->state(fn (Customer $record) => Money::format($record->balance()))
                    ->color(fn (Customer $record) => $record->balance() > 0 ? 'danger' : 'success'),
                Infolists\Components\TextEntry::make('credit_limit')->formatStateUsing(fn ($state) => $state === null ? 'No limit' : Money::format($state))->placeholder('No limit'),
                Infolists\Components\TextEntry::make('available_credit')->label('Available credit')
                    ->state(fn (Customer $record) => $record->availableCredit() === null ? 'No limit' : Money::format($record->availableCredit())),
                Infolists\Components\TextEntry::make('terms')->label('Payment terms')->state(fn (Customer $record) => $record->termsDays() . ' days'),
            ])->columns(4),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('code')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('name')->searchable()->sortable()->description(fn (Customer $record) => $record->contact_person),
                Tables\Columns\TextColumn::make('phone')->searchable(),
                Tables\Columns\TextColumn::make('kra_pin')->label('KRA PIN')->searchable()->toggleable(),
                Tables\Columns\TextColumn::make('balance')->label('Balance')->alignEnd()
                    ->state(fn (Customer $record) => $record->balance())
                    ->formatStateUsing(fn ($state) => Money::format($state))
                    ->color(fn ($state) => $state > 0 ? 'danger' : null),
                Tables\Columns\TextColumn::make('credit_limit')->alignEnd()->toggleable(isToggledHiddenByDefault: true)
                    ->formatStateUsing(fn ($state) => Money::format($state)),
                Tables\Columns\IconColumn::make('is_active')->boolean()->label('Active'),
            ])
            ->defaultSort('name')
            ->filters([
                Tables\Filters\SelectFilter::make('type')->options(Customer::TYPES),
                Tables\Filters\TernaryFilter::make('is_active')->label('Active'),
                Tables\Filters\TrashedFilter::make(),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'code', 'phone', 'kra_pin', 'email'];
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
}
