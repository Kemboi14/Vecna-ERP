<?php

namespace Modules\Finance\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Core\Filament\Concerns\ChecksModuleAccess;
use Modules\Core\Support\Money;
use Modules\CRM\Models\Supplier;
use Modules\Finance\Exceptions\AccountingException;
use Modules\Finance\Filament\Resources\ExpenseResource\Pages;
use Modules\Finance\Models\Account;
use Modules\Finance\Models\Expense;
use Modules\Finance\Models\ExpenseCategory;
use Modules\Finance\Services\AuditService;
use Modules\Finance\Services\ExpenseService;
use Modules\Finance\Services\VatCalculationService;
use Modules\Inventory\Models\Location;

class ExpenseResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = Expense::class;
    protected static ?string $navigationIcon = 'heroicon-o-banknotes';
    protected static ?string $navigationGroup = 'Accounting';
    protected static ?int $navigationSort = 20;
    protected static ?string $recordTitleAttribute = 'number';

    public const STATUS_COLOURS = [
        'draft' => 'gray', 'submitted' => 'warning', 'approved' => 'info', 'rejected' => 'danger', 'paid' => 'success', 'void' => 'gray',
    ];

    protected static function module(): string
    {
        return 'finance';
    }

    public static function canEdit(Model $record): bool
    {
        return static::userCan(static::managePermission()) && $record->isEditable();
    }

    public static function canDelete(Model $record): bool
    {
        return false; // expenses are voided, never deleted
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    /** Payment method for a cash account (for the expense's payment_method field). */
    public static function methodFor(Account $account): string
    {
        return match ($account->system_key) {
            'mpesa' => 'mpesa',
            'bank' => 'bank',
            'card_clearing' => 'card',
            default => 'cash',
        };
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Expense')->columns(3)->schema([
                Forms\Components\DatePicker::make('expense_date')->label('Date')->native(false)->displayFormat('d M Y')->default(today())->required()->maxDate(today()->addDay()),
                Forms\Components\Select::make('expense_category_id')->label('Category')->required()->searchable()
                    ->options(fn () => ExpenseCategory::query()->active()->orderBy('name')->pluck('name', 'id'))
                    ->live()
                    ->afterStateUpdated(function ($state, Set $set) {
                        if ($category = ExpenseCategory::query()->find($state)) {
                            $set('tax_category', $category->default_tax_category ?: 'exempt');
                        }
                    }),
                Forms\Components\Select::make('account_id')->label('Expense account')->searchable()
                    ->options(fn () => Account::query()->postable()->whereIn('type', ['expense', 'asset'])->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => $a->full_name]))
                    ->placeholder(fn (Get $get) => ($account = ExpenseCategory::query()->find($get('expense_category_id'))?->account) ? "Category default: {$account->full_name}" : 'Category default')
                    ->helperText('Leave empty to use the category\'s account.'),
                Forms\Components\TextInput::make('description')->required()->maxLength(255)->columnSpan(2),
                Forms\Components\Select::make('location_id')->label('Branch / location')
                    ->options(fn () => Location::query()->orderBy('name')->pluck('name', 'id'))->searchable(),
            ]),
            Forms\Components\Section::make('Payee')->columns(3)->schema([
                Forms\Components\Select::make('supplier_id')->label('Supplier')->searchable()
                    ->options(fn () => Supplier::query()->orderBy('name')->limit(500)->pluck('name', 'id'))
                    ->live()
                    ->afterStateUpdated(function ($state, Set $set) {
                        if ($supplier = Supplier::query()->find($state)) {
                            $set('payee_name', $supplier->name);
                            $set('payee_kra_pin', $supplier->kra_pin);
                        }
                    }),
                Forms\Components\TextInput::make('payee_name')->label('Payee name')->maxLength(255),
                Forms\Components\TextInput::make('payee_kra_pin')->label('Supplier KRA PIN')->maxLength(11)
                    ->regex('/^[AP]\d{9}[A-Z]$/i')
                    ->validationMessages(['regex' => 'A KRA PIN looks like P051234567X (letter, 9 digits, letter).'])
                    ->helperText('Required by KRA to claim input VAT.'),
                Forms\Components\TextInput::make('reference')->label('Receipt / invoice no. (ETR)')->maxLength(100),
            ]),
            Forms\Components\Section::make('Amount')->columns(4)->schema([
                Forms\Components\Select::make('tax_category')->label('VAT')->options(VatCalculationService::categoryOptions())->default('exempt')->required()->live(),
                Forms\Components\Toggle::make('amounts_include_vat')->label('Amount includes VAT')->default(true)->inline(false)->live(),
                Forms\Components\TextInput::make('amount')->label('Amount (KES)')->numeric()->minValue(0.01)->required()->live(onBlur: true),
                Forms\Components\Placeholder::make('computed')->label('Net / VAT / Total')->content(function (Get $get) {
                    $a = app(ExpenseService::class)->amounts((float) $get('amount'), $get('tax_category'), (bool) $get('amounts_include_vat'));

                    return sprintf('%s + %s = %s', number_format($a['net_amount'], 2), number_format($a['vat_amount'], 2), Money::format($a['total_amount']));
                }),
            ]),
            Forms\Components\Section::make('Receipt and notes')->columns(2)->schema([
                Forms\Components\FileUpload::make('attachments')->label('Receipt / invoice (PDF or photo)')
                    ->disk('local')->directory('expenses')->visibility('private')
                    ->multiple()->maxFiles(5)->maxSize(5120)
                    ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
                    ->downloadable()->previewable(false),
                Forms\Components\Textarea::make('notes')->rows(3),
            ]),
            Forms\Components\Section::make('Payment')->columns(3)
                ->visible(fn (string $operation) => $operation === 'create' && auth()->user()?->can('finance.approve'))
                ->schema([
                    Forms\Components\Toggle::make('pay_now')->label('Record as paid now')->inline(false)->live()
                        ->helperText('Approves the expense and records the payment in one step.'),
                    Forms\Components\Select::make('paid_from_account_id')->label('Paid from')
                        ->options(fn () => Account::query()->cashAccounts()->orderBy('code')->pluck('name', 'id'))
                        ->required(fn (Get $get) => (bool) $get('pay_now'))->visible(fn (Get $get) => (bool) $get('pay_now')),
                    Forms\Components\TextInput::make('payment_reference')->label('Payment reference (e.g. M-Pesa code)')->maxLength(100)
                        ->visible(fn (Get $get) => (bool) $get('pay_now')),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('expense_date')->orderByDesc('id'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with('category'))
            ->columns([
                Tables\Columns\TextColumn::make('number')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('expense_date')->label('Date')->date('d M Y')->sortable(),
                Tables\Columns\TextColumn::make('category.name')->label('Category')->toggleable(),
                Tables\Columns\TextColumn::make('description')->searchable()->limit(40),
                Tables\Columns\TextColumn::make('payee_name')->label('Payee')->searchable()->toggleable(),
                Tables\Columns\TextColumn::make('vat_amount')->label('VAT')->alignEnd()->formatStateUsing(fn ($state) => Money::format($state, null))->toggleable(),
                Tables\Columns\TextColumn::make('total_amount')->label('Total')->alignEnd()->formatStateUsing(fn ($state) => Money::format($state))->sortable(),
                Tables\Columns\TextColumn::make('status')->badge()->formatStateUsing(fn ($state) => Expense::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => static::STATUS_COLOURS[$state] ?? 'gray'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(Expense::STATUSES)->multiple(),
                Tables\Filters\SelectFilter::make('expense_category_id')->label('Category')->relationship('category', 'name'),
                Tables\Filters\Filter::make('expense_date')->form([
                    Forms\Components\DatePicker::make('from')->native(false),
                    Forms\Components\DatePicker::make('until')->native(false),
                ])->query(fn (Builder $query, array $data) => $query
                    ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('expense_date', '>=', $d))
                    ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('expense_date', '<=', $d))),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
                Tables\Actions\ActionGroup::make(static::workflowActions(Tables\Actions\Action::class)),
            ]);
    }

    /**
     * Submit / Approve / Reject / Pay / Void, built for either table actions or page header actions.
     *
     * @param class-string<\Filament\Actions\Action|\Filament\Tables\Actions\Action> $class
     * @return list<\Filament\Actions\Action|\Filament\Tables\Actions\Action>
     */
    public static function workflowActions(string $class): array
    {
        $can = fn (string $permission) => (bool) auth()->user()?->can($permission);
        $run = function (string $title, callable $callback) {
            try {
                $callback(app(ExpenseService::class));
                Notification::make()->success()->title($title)->send();
            } catch (AccountingException $e) {
                Notification::make()->danger()->title('Action failed')->body($e->getMessage())->send();
            }
        };

        return [
            $class::make('submit')->label('Submit for approval')->icon('heroicon-o-paper-airplane')
                ->visible(fn (Expense $record) => in_array($record->status, [Expense::STATUS_DRAFT, Expense::STATUS_REJECTED], true) && $can('finance.manage'))
                ->requiresConfirmation()
                ->action(fn (Expense $record) => $run('Expense submitted', fn ($s) => $s->submit($record))),

            $class::make('approve')->icon('heroicon-o-check')->color('success')
                ->visible(fn (Expense $record) => in_array($record->status, [Expense::STATUS_DRAFT, Expense::STATUS_SUBMITTED], true) && $can('finance.approve'))
                ->requiresConfirmation()
                ->modalDescription(fn (Expense $record) => sprintf(
                    'Posts %s to the expense account%s and Accounts Payable on %s.',
                    Money::format($record->total_amount), (float) $record->vat_amount > 0 && $record->tax_category === 'standard' ? ' and input VAT' : '', $record->expense_date->format('d M Y'),
                ))
                ->action(fn (Expense $record) => $run('Expense approved and posted', fn ($s) => $s->approve($record))),

            $class::make('reject')->icon('heroicon-o-x-mark')->color('danger')
                ->visible(fn (Expense $record) => $record->status === Expense::STATUS_SUBMITTED && $can('finance.approve'))
                ->form([Forms\Components\Textarea::make('reason')->required()->maxLength(500)])
                ->action(fn (Expense $record, array $data) => $run('Expense rejected', fn ($s) => $s->reject($record, $data['reason']))),

            $class::make('pay')->label('Record payment')->icon('heroicon-o-banknotes')->color('success')
                ->visible(fn (Expense $record) => $record->status === Expense::STATUS_APPROVED && $can('finance.approve'))
                ->form([
                    Forms\Components\Select::make('account_id')->label('Paid from')->required()
                        ->options(fn () => Account::query()->cashAccounts()->orderBy('code')->pluck('name', 'id')),
                    Forms\Components\DatePicker::make('paid_date')->native(false)->displayFormat('d M Y')->default(today())->required(),
                    Forms\Components\TextInput::make('reference')->label('Payment reference (M-Pesa code, cheque no.)')->maxLength(100),
                ])
                ->action(function (Expense $record, array $data) use ($run) {
                    $account = Account::query()->findOrFail($data['account_id']);
                    $run('Payment recorded', fn ($s) => $s->pay($record, $account, Carbon::parse($data['paid_date'])->toDateString(), $data['reference'] ?? null, static::methodFor($account)));
                }),

            $class::make('void')->icon('heroicon-o-no-symbol')->color('danger')
                ->visible(fn (Expense $record) => $record->status !== Expense::STATUS_VOID && $can('finance.approve'))
                ->requiresConfirmation()
                ->modalDescription('Voiding reverses the expense\'s ledger entries and VAT. This cannot be undone.')
                ->form([Forms\Components\Textarea::make('reason')->required()->maxLength(500)])
                ->action(fn (Expense $record, array $data) => $run('Expense voided', fn ($s) => $s->void($record, $data['reason']))),
        ];
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make()->columns(4)->schema([
                Infolists\Components\TextEntry::make('number'),
                Infolists\Components\TextEntry::make('expense_date')->label('Date')->date('d M Y'),
                Infolists\Components\TextEntry::make('status')->badge()->formatStateUsing(fn ($state) => Expense::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => static::STATUS_COLOURS[$state] ?? 'gray'),
                Infolists\Components\TextEntry::make('category.name')->label('Category'),
                Infolists\Components\TextEntry::make('description')->columnSpan(2),
                Infolists\Components\TextEntry::make('account')->label('Expense account')
                    ->state(fn (Expense $r) => Account::query()->find($r->expenseAccountId())?->full_name),
                Infolists\Components\TextEntry::make('branch.name')->label('Branch')->placeholder('Head office'),
                Infolists\Components\TextEntry::make('payee_name')->label('Payee')->placeholder('—'),
                Infolists\Components\TextEntry::make('payee_kra_pin')->label('KRA PIN')->placeholder('—'),
                Infolists\Components\TextEntry::make('reference')->label('Receipt / invoice no.')->placeholder('—'),
                Infolists\Components\TextEntry::make('tax_category')->label('VAT')->formatStateUsing(fn ($state) => VatCalculationService::categoryOptions()[$state] ?? $state),
                Infolists\Components\TextEntry::make('net_amount')->label('Net')->formatStateUsing(fn ($state) => Money::format($state)),
                Infolists\Components\TextEntry::make('vat_amount')->label('VAT')->formatStateUsing(fn ($state) => Money::format($state)),
                Infolists\Components\TextEntry::make('total_amount')->label('Total')->formatStateUsing(fn ($state) => Money::format($state))->weight('bold'),
                Infolists\Components\TextEntry::make('paidFromAccount.name')->label('Paid from')->placeholder('Unpaid'),
                Infolists\Components\TextEntry::make('journalEntry.number')->label('Cost entry')->placeholder('—')
                    ->url(fn (Expense $r) => $r->journal_entry_id ? JournalEntryResource::getUrl('view', ['record' => $r->journal_entry_id]) : null),
                Infolists\Components\TextEntry::make('paymentJournalEntry.number')->label('Payment entry')->placeholder('—')
                    ->url(fn (Expense $r) => $r->payment_journal_entry_id ? JournalEntryResource::getUrl('view', ['record' => $r->payment_journal_entry_id]) : null),
                Infolists\Components\TextEntry::make('approver.name')->label('Approved by')->placeholder('—'),
                Infolists\Components\TextEntry::make('rejection_reason')->placeholder('—')->visible(fn (Expense $r) => filled($r->rejection_reason)),
                Infolists\Components\TextEntry::make('attachments')->label('Attachments')
                    ->state(fn (Expense $r) => collect($r->attachments ?? [])->map(fn ($p) => basename($p))->implode(', ') ?: null)->placeholder('None'),
                Infolists\Components\TextEntry::make('notes')->placeholder('—')->columnSpanFull(),
            ]),
            Infolists\Components\Section::make('Audit trail')->collapsible()->collapsed()->schema([
                Infolists\Components\RepeatableEntry::make('audit')->hiddenLabel()->columns(4)
                    ->state(fn (Expense $r) => app(AuditService::class)->trail($r)->map(fn ($log) => [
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
            'index' => Pages\ListExpenses::route('/'),
            'create' => Pages\CreateExpense::route('/create'),
            'view' => Pages\ViewExpense::route('/{record}'),
            'edit' => Pages\EditExpense::route('/{record}/edit'),
        ];
    }
}
