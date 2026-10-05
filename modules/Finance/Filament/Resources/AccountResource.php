<?php

namespace Modules\Finance\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Unique;
use Modules\Core\Filament\Concerns\ChecksModuleAccess;
use Modules\Core\Support\Money;
use Modules\Finance\Filament\Resources\AccountResource\Pages;
use Modules\Finance\Models\Account;
use Modules\Finance\Models\JournalEntry;

class AccountResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = Account::class;
    protected static ?string $navigationIcon = 'heroicon-o-list-bullet';
    protected static ?string $navigationGroup = 'Accounting';
    protected static ?string $navigationLabel = 'Chart of accounts';
    protected static ?string $modelLabel = 'account';
    protected static ?int $navigationSort = 10;
    protected static ?string $recordTitleAttribute = 'name';

    /** @var array<int, float>|null balances (normal direction) for the list, computed once per request */
    protected static ?array $balances = null;

    protected static function module(): string
    {
        return 'finance';
    }

    /** Which subtypes belong to which account type. */
    public const SUBTYPES_BY_TYPE = [
        'asset' => ['header', 'cash', 'current_asset', 'inventory', 'fixed_asset'],
        'liability' => ['header', 'current_liability', 'tax_liability', 'statutory_liability', 'long_term_liability'],
        'equity' => ['header', 'equity'],
        'revenue' => ['header', 'operating_revenue', 'other_revenue'],
        'expense' => ['header', 'cost_of_sales', 'operating_expense', 'other_expense'],
    ];

    public static function canDelete(Model $record): bool
    {
        return static::userCan(static::managePermission()) && $record->canBeDeleted();
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        $locked = fn (?Account $record) => $record !== null && ($record->is_system || $record->lines()->exists());

        return $form->schema([
            Forms\Components\Section::make()->columns(2)->schema([
                Forms\Components\TextInput::make('code')->required()->maxLength(20)
                    ->unique(ignoreRecord: true)
                    ->disabled(fn (?Account $record) => $record?->is_system)
                    ->helperText('1xxx assets, 2xxx liabilities, 3xxx equity, 4xxx revenue, 5xxx cost of sales, 6xxx expenses.'),
                Forms\Components\TextInput::make('name')->required()->maxLength(255),
                Forms\Components\Select::make('type')->options(Account::TYPES)->required()->live()
                    ->disabled($locked)
                    ->helperText(fn (?Account $record) => $locked($record) ? 'Locked: system account or account with postings.' : null),
                Forms\Components\Select::make('subtype')->required()
                    ->options(fn (Get $get) => collect(self::SUBTYPES_BY_TYPE[$get('type')] ?? [])->mapWithKeys(fn ($s) => [$s => Account::SUBTYPES[$s]]))
                    ->disabled($locked)->live(),
                Forms\Components\Select::make('parent_id')->label('Parent (group)')
                    ->options(fn (Get $get, ?Account $record) => Account::query()->where('is_postable', false)
                        ->when($get('type'), fn ($q, $type) => $q->where('type', $type))
                        ->when($record, fn ($q) => $q->whereKeyNot($record->id))
                        ->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => $a->full_name]))
                    ->searchable(),
                Forms\Components\Placeholder::make('system_key')->label('System key')
                    ->content(fn (?Account $record) => $record?->system_key ?: '—')
                    ->helperText('Used by automatic postings; cannot be changed.')
                    ->visible(fn (?Account $record) => $record?->is_system),
                Forms\Components\Toggle::make('is_postable')->label('Postable (uncheck for a group/header account)')->default(true)
                    ->disabled($locked),
                Forms\Components\Toggle::make('is_cash_account')->label('Cash, bank or M-Pesa account (selectable for payments)')
                    ->visible(fn (Get $get) => $get('type') === 'asset')
                    ->disabled(fn (?Account $record) => $record?->is_system),
                Forms\Components\Toggle::make('is_active')->label('Active')->default(true),
                Forms\Components\Textarea::make('description')->rows(2)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->paginated(false) // the whole chart is shown as one tree
            ->columns([
                Tables\Columns\TextColumn::make('code')->searchable()->sortable()->weight(fn (Account $r) => $r->is_postable ? null : 'bold'),
                Tables\Columns\TextColumn::make('name')->searchable()
                    ->formatStateUsing(fn (Account $record, $state) => str_repeat('— ', static::depth($record)) . $state)
                    ->weight(fn (Account $r) => $r->is_postable ? null : 'bold')
                    ->description(fn (Account $r) => $r->system_key ? 'System' : null),
                Tables\Columns\TextColumn::make('type')->badge()->formatStateUsing(fn ($state) => Account::TYPES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        'asset' => 'info', 'liability' => 'warning', 'equity' => 'gray', 'revenue' => 'success', default => 'danger',
                    }),
                Tables\Columns\TextColumn::make('subtype')->formatStateUsing(fn ($state) => Account::SUBTYPES[$state] ?? $state)->toggleable(),
                Tables\Columns\TextColumn::make('balance')->label('Balance today')->alignEnd()
                    ->state(fn (Account $record) => static::balanceOf($record))
                    ->formatStateUsing(fn ($state) => Money::format($state)),
                Tables\Columns\IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('type')->options(Account::TYPES),
                Tables\Filters\TernaryFilter::make('is_active')->label('Active')->default(true),
                Tables\Filters\TernaryFilter::make('is_cash_account')->label('Cash / bank accounts'),
            ])
            ->actions([
                Tables\Actions\Action::make('ledger')->label('Ledger')->icon('heroicon-o-book-open')
                    ->url(fn (Account $record) => static::getUrl('ledger', ['record' => $record]))
                    ->visible(fn (Account $record) => $record->is_postable),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()
                    ->modalDescription('Only accounts without postings or sub-accounts can be deleted. Deactivate it instead to keep its history.'),
            ]);
    }

    /** Depth in the account tree, for indentation. */
    protected static function depth(Account $account): int
    {
        static $parents = null;
        $parents ??= Account::query()->pluck('parent_id', 'id')->all();

        $depth = 0;
        $id = $account->parent_id;

        while ($id && $depth < 6) {
            $depth++;
            $id = $parents[$id] ?? null;
        }

        return $depth;
    }

    /** Balance today in the account's normal direction; header accounts show the total of their sub-accounts. */
    public static function balanceOf(Account $account): float
    {
        if (static::$balances === null) {
            $net = DB::table('journal_entry_lines as l')
                ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
                ->whereIn('e.status', [JournalEntry::STATUS_POSTED, JournalEntry::STATUS_REVERSED])
                ->whereDate('e.entry_date', '<=', today()->toDateString())
                ->groupBy('l.account_id')
                ->selectRaw('l.account_id, SUM(l.debit) - SUM(l.credit) as net')
                ->pluck('net', 'account_id')->map(fn ($v) => (float) $v)->all();

            $accounts = Account::query()->get(['id', 'parent_id', 'normal_balance']);
            $children = $accounts->groupBy('parent_id');
            $totals = [];

            $sum = function (int $id) use (&$sum, &$totals, $net, $children): float {
                return $totals[$id] ??= ($net[$id] ?? 0.0) + ($children->get($id)?->sum(fn ($c) => $sum($c->id)) ?? 0.0);
            };

            static::$balances = $accounts->mapWithKeys(fn ($a) => [$a->id => Money::round(($a->normal_balance === 'debit' ? 1 : -1) * $sum($a->id))])->all();
        }

        return static::$balances[$account->id] ?? 0.0;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAccounts::route('/'),
            'create' => Pages\CreateAccount::route('/create'),
            'edit' => Pages\EditAccount::route('/{record}/edit'),
            'ledger' => Pages\AccountLedger::route('/{record}/ledger'),
        ];
    }
}
