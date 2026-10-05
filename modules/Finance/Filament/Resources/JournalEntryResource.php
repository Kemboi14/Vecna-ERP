<?php

namespace Modules\Finance\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Modules\Core\Filament\Concerns\ChecksModuleAccess;
use Modules\Core\Support\Money;
use Modules\CRM\Models\Customer;
use Modules\CRM\Models\Supplier;
use Modules\Finance\Exceptions\AccountingException;
use Modules\Finance\Filament\Resources\JournalEntryResource\Pages;
use Modules\Finance\Models\Account;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Services\AuditService;
use Modules\Finance\Services\JournalService;

class JournalEntryResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = JournalEntry::class;
    protected static ?string $navigationIcon = 'heroicon-o-document-text';
    protected static ?string $navigationGroup = 'Accounting';
    protected static ?string $navigationLabel = 'Journal entries';
    protected static ?string $modelLabel = 'journal entry';
    protected static ?string $pluralModelLabel = 'journal entries';
    protected static ?int $navigationSort = 11;
    protected static ?string $recordTitleAttribute = 'number';

    public const SOURCE_LABELS = [
        'invoice' => 'Invoice', 'customer_payment' => 'Customer receipt', 'credit_note' => 'Credit note', 'pos_sale' => 'POS sale',
        'bill' => 'Supplier bill', 'supplier_payment' => 'Supplier payment', 'goods_received' => 'Goods received', 'expense' => 'Expense',
        'stock_adjustment' => 'Stock adjustment', 'stock_transfer' => 'Stock transfer', 'payroll_run' => 'Payroll', 'mpesa_transaction' => 'M-Pesa',
    ];

    protected static function module(): string
    {
        return 'finance';
    }

    protected static function managePermission(): string
    {
        return 'finance.post';
    }

    public static function canEdit(Model $record): bool
    {
        return false; // posted entries are immutable: reverse instead
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    /** @return array<string, array<int, string>> postable accounts grouped by type */
    public static function accountOptions(): array
    {
        return Account::query()->postable()->orderBy('code')->get()
            ->groupBy(fn (Account $a) => Account::TYPES[$a->type] ?? $a->type)
            ->map(fn ($accounts) => $accounts->mapWithKeys(fn (Account $a) => [$a->id => $a->full_name])->all())
            ->all();
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Journal')->columns(3)->schema([
                Forms\Components\DatePicker::make('entry_date')->label('Date')->native(false)->displayFormat('d M Y')->default(today())->required(),
                Forms\Components\TextInput::make('reference')->maxLength(100)->placeholder('Optional, e.g. supporting document no.'),
                Forms\Components\TextInput::make('description')->label('Narration')->required()->maxLength(255)->columnSpanFull(),
                Forms\Components\Textarea::make('notes')->rows(2)->columnSpanFull(),
            ]),
            Forms\Components\Section::make('Lines')->schema([
                Forms\Components\Repeater::make('lines')
                    ->hiddenLabel()
                    ->minItems(2)
                    ->defaultItems(2)
                    ->reorderable(false)
                    ->live()
                    ->columns(12)
                    ->addActionLabel('Add line')
                    ->schema([
                        Forms\Components\Select::make('account_id')->label('Account')->options(fn () => static::accountOptions())
                            ->searchable()->required()->columnSpan(3)->live(),
                        Forms\Components\Select::make('party_type')->label('Party')->options(['customer' => 'Customer', 'supplier' => 'Supplier'])
                            ->placeholder('None')->live()->afterStateUpdated(fn (Forms\Set $set) => $set('party_id', null))->columnSpan(2),
                        Forms\Components\Select::make('party_id')->label('Customer / supplier')
                            ->options(fn (Get $get) => match ($get('party_type')) {
                                'customer' => Customer::query()->orderBy('name')->limit(500)->pluck('name', 'id'),
                                'supplier' => Supplier::query()->orderBy('name')->limit(500)->pluck('name', 'id'),
                                default => [],
                            })
                            ->searchable()->requiredWith('party_type')->disabled(fn (Get $get) => blank($get('party_type')))->columnSpan(2),
                        Forms\Components\TextInput::make('description')->label('Line description')->maxLength(255)->columnSpan(3),
                        Forms\Components\TextInput::make('debit')->numeric()->minValue(0)->live(onBlur: true)->columnSpan(1),
                        Forms\Components\TextInput::make('credit')->numeric()->minValue(0)->live(onBlur: true)->columnSpan(1),
                    ]),
                Forms\Components\Placeholder::make('balance')->hiddenLabel()->content(function (Get $get) {
                    $lines = collect($get('lines') ?? []);
                    $debit = Money::round($lines->sum(fn ($l) => (float) ($l['debit'] ?? 0)));
                    $credit = Money::round($lines->sum(fn ($l) => (float) ($l['credit'] ?? 0)));
                    $diff = Money::round($debit - $credit);
                    $ok = $diff == 0.0 && $debit > 0;
                    $colour = $ok ? 'rgb(4 120 87)' : 'rgb(185 28 28)';
                    $status = $ok ? 'Balanced' : ($debit == 0.0 ? 'Enter amounts' : 'Out of balance by ' . number_format(abs($diff), 2));

                    return new HtmlString(sprintf(
                        '<div style="display:flex;gap:24px;justify-content:flex-end;font-variant-numeric:tabular-nums"><span>Debits <strong>%s</strong></span><span>Credits <strong>%s</strong></span><span style="color:%s;font-weight:700">%s</span></div>',
                        e(number_format($debit, 2)), e(number_format($credit, 2)), $colour, e($status),
                    ));
                }),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('reversalOf:id'))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('entry_date')->orderByDesc('id'))
            ->columns([
                Tables\Columns\TextColumn::make('number')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('entry_date')->label('Date')->date('d M Y')->sortable(),
                Tables\Columns\TextColumn::make('description')->searchable()->limit(60)->wrap(),
                Tables\Columns\TextColumn::make('reference')->searchable()->toggleable(),
                Tables\Columns\TextColumn::make('source_type')->label('Source')->badge()->color('gray')
                    ->formatStateUsing(fn ($state) => static::SOURCE_LABELS[$state] ?? ucfirst(str_replace('_', ' ', (string) $state)))
                    ->placeholder('Manual'),
                Tables\Columns\TextColumn::make('total_debit')->label('Amount')->alignEnd()->formatStateUsing(fn ($state) => Money::format($state)),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state, JournalEntry $r) => $r->reversal_of_id ? 'Reversal' : ucfirst($state))
                    ->color(fn ($state, JournalEntry $r) => $r->reversal_of_id ? 'warning' : ($state === 'reversed' ? 'danger' : 'success')),
                Tables\Columns\IconColumn::make('is_manual')->label('Manual')->boolean()->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(['posted' => 'Posted', 'reversed' => 'Reversed']),
                Tables\Filters\TernaryFilter::make('is_manual')->label('Manual journals'),
                Tables\Filters\SelectFilter::make('source_type')->label('Source')->options(static::SOURCE_LABELS),
                Tables\Filters\Filter::make('entry_date')->form([
                    Forms\Components\DatePicker::make('from')->native(false),
                    Forms\Components\DatePicker::make('until')->native(false),
                ])->query(fn (Builder $q, array $data) => $q
                    ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('entry_date', '>=', $d))
                    ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('entry_date', '<=', $d))),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                static::reverseTableAction(),
            ]);
    }

    public static function canReverse(JournalEntry $entry): bool
    {
        return $entry->canBeReversed() && ($entry->is_manual || $entry->source_type === null) && (bool) auth()->user()?->can('finance.post');
    }

    /** @return array<int, Forms\Components\Component> */
    public static function reverseForm(): array
    {
        return [
            Forms\Components\Textarea::make('reason')->required()->maxLength(500),
            Forms\Components\DatePicker::make('date')->label('Reversal date')->native(false)->displayFormat('d M Y')->default(today())->required()
                ->helperText('Usually today, or the first day of the next open period.'),
        ];
    }

    public static function reverse(JournalEntry $entry, array $data): ?JournalEntry
    {
        try {
            $reversal = app(JournalService::class)->reverse($entry, $data['reason'], Carbon::parse($data['date'])->toDateString());
            Notification::make()->success()->title("Reversed by {$reversal->number}")->send();

            return $reversal;
        } catch (AccountingException $e) {
            Notification::make()->danger()->title('Could not reverse the entry')->body($e->getMessage())->send();

            return null;
        }
    }

    protected static function reverseTableAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('reverse')->icon('heroicon-o-arrow-uturn-left')->color('danger')
            ->visible(fn (JournalEntry $record) => static::canReverse($record))
            ->requiresConfirmation()
            ->modalDescription('A reversing entry with debits and credits swapped will be posted. The original stays in the ledger.')
            ->form(static::reverseForm())
            ->action(fn (JournalEntry $record, array $data) => static::reverse($record, $data));
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        $money = fn ($state) => (float) $state == 0.0 ? '' : Money::format($state, null);

        return $infolist->schema([
            Infolists\Components\Section::make()->columns(4)->schema([
                Infolists\Components\TextEntry::make('number'),
                Infolists\Components\TextEntry::make('entry_date')->label('Date')->date('d M Y'),
                Infolists\Components\TextEntry::make('status')->badge()
                    ->formatStateUsing(fn ($state, JournalEntry $r) => $r->reversal_of_id ? 'Reversal' : ucfirst($state))
                    ->color(fn ($state) => $state === 'reversed' ? 'danger' : 'success'),
                Infolists\Components\TextEntry::make('total_debit')->label('Total')->formatStateUsing(fn ($state) => Money::format($state)),
                Infolists\Components\TextEntry::make('description')->label('Narration')->columnSpan(2),
                Infolists\Components\TextEntry::make('reference')->placeholder('—'),
                Infolists\Components\TextEntry::make('source_type')->label('Source document')
                    ->state(fn (JournalEntry $r) => $r->source_type ? (static::SOURCE_LABELS[$r->source_type] ?? $r->source_type) . ' ' . ($r->reference ?? "#{$r->source_id}") : 'Manual journal')
                    ->url(fn (JournalEntry $r) => $r->source_type === 'expense' && $r->source_id ? ExpenseResource::getUrl('view', ['record' => $r->source_id]) : null),
                Infolists\Components\TextEntry::make('reversalOf.number')->label('Reverses')->placeholder('—')
                    ->url(fn (JournalEntry $r) => $r->reversal_of_id ? static::getUrl('view', ['record' => $r->reversal_of_id]) : null),
                Infolists\Components\TextEntry::make('reversedBy.number')->label('Reversed by')->placeholder('—')
                    ->url(fn (JournalEntry $r) => $r->reversed_by_id ? static::getUrl('view', ['record' => $r->reversed_by_id]) : null),
                Infolists\Components\TextEntry::make('poster.name')->label('Posted by')->placeholder('System'),
                Infolists\Components\TextEntry::make('posted_at')->label('Posted at')->dateTime('d M Y H:i'),
                Infolists\Components\TextEntry::make('notes')->placeholder('—')->columnSpanFull(),
            ]),
            Infolists\Components\Section::make('Lines')->schema([
                Infolists\Components\RepeatableEntry::make('lines')->hiddenLabel()->columns(6)->schema([
                    Infolists\Components\TextEntry::make('account.full_name')->label('Account')->columnSpan(2)
                        ->url(fn ($record) => AccountResource::getUrl('ledger', ['record' => $record->account_id])),
                    Infolists\Components\TextEntry::make('party')->label('Party')
                        ->state(fn ($record) => $record->party_type ? (optional($record->party)->name ?? "{$record->party_type} #{$record->party_id}") : null)->placeholder('—'),
                    Infolists\Components\TextEntry::make('description')->placeholder('—'),
                    Infolists\Components\TextEntry::make('debit')->formatStateUsing($money)->alignEnd(),
                    Infolists\Components\TextEntry::make('credit')->formatStateUsing($money)->alignEnd(),
                ]),
            ]),
            Infolists\Components\Section::make('Audit trail')->collapsible()->collapsed()->schema([
                Infolists\Components\RepeatableEntry::make('audit')->hiddenLabel()->columns(4)
                    ->state(fn (JournalEntry $r) => app(AuditService::class)->trail($r)->map(fn ($log) => [
                        'when' => $log->created_at?->format('d M Y H:i'),
                        'event' => ucfirst($log->event),
                        'user' => $log->user?->name ?? 'System',
                        'description' => $log->description ?: ($log->new_values ? implode(', ', array_keys($log->new_values)) : ''),
                    ])->all())
                    ->schema([
                        Infolists\Components\TextEntry::make('when'),
                        Infolists\Components\TextEntry::make('event')->badge(),
                        Infolists\Components\TextEntry::make('user'),
                        Infolists\Components\TextEntry::make('description')->limit(120),
                    ]),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListJournalEntries::route('/'),
            'create' => Pages\CreateJournalEntry::route('/create'),
            'view' => Pages\ViewJournalEntry::route('/{record}'),
        ];
    }
}
