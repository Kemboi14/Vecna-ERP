<?php

namespace Modules\Finance\Filament\Resources;

use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Filament\Concerns\ChecksModuleAccess;
use Modules\Core\Support\Money;
use Modules\Finance\Exceptions\AccountingException;
use Modules\Finance\Filament\Resources\TransactionResource\Pages;
use Modules\Finance\Models\Account;
use Modules\Finance\Models\JournalEntryLine;
use Modules\Finance\Models\Transaction;
use Modules\Finance\Services\BankReconciliationService;

/**
 * Bank / M-Pesa statement lines: import, match to the ledger, reconcile.
 */
class TransactionResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = Transaction::class;
    protected static ?string $navigationIcon = 'heroicon-o-building-office-2';
    protected static ?string $navigationGroup = 'Accounting';
    protected static ?string $navigationLabel = 'Bank statement lines';
    protected static ?string $modelLabel = 'statement line';
    protected static ?int $navigationSort = 50;

    public const STATUS_COLOURS = ['unreconciled' => 'warning', 'reconciled' => 'success', 'ignored' => 'gray'];

    protected static function module(): string
    {
        return 'finance';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return static::userCan(static::managePermission()) && $record->status === Transaction::STATUS_UNRECONCILED;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    protected static function run(string $title, callable $callback): void
    {
        try {
            $result = $callback(app(BankReconciliationService::class));
            Notification::make()->success()->title(is_string($result) ? $result : $title)->send();
        } catch (AccountingException $e) {
            Notification::make()->danger()->title('Action failed')->body($e->getMessage())->send();
        }
    }

    /** Ledger lines a statement line may be matched to: suggestions first, then other same-direction lines. */
    public static function matchOptions(Transaction $record): array
    {
        $service = app(BankReconciliationService::class);
        $label = fn (JournalEntryLine $l) => sprintf('%s · %s · %s · %s', $l->journalEntry->entry_date->format('d M Y'), $l->journalEntry->number,
            mb_strimwidth($l->description ?: $l->journalEntry->description, 0, 50, '…'), Money::format(abs($l->amount())));

        $suggested = $service->suggestMatches($record, 14);
        $others = $service->unreconciledLines($record->account)
            ->where($record->amount() >= 0 ? 'debit' : 'credit', '>', 0)
            ->whereNotIn('id', $suggested->pluck('id'))
            ->latest('id')->limit(100)->get();

        return array_filter([
            'Suggested (same amount, ±14 days)' => $suggested->mapWithKeys(fn ($l) => [$l->id => $label($l)])->all(),
            'Other unreconciled lines' => $others->mapWithKeys(fn ($l) => [$l->id => $label($l)])->all(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('transaction_date')->orderByDesc('id'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['account', 'journalEntryLine.journalEntry']))
            ->columns([
                Tables\Columns\TextColumn::make('transaction_date')->label('Date')->date('d M Y')->sortable(),
                Tables\Columns\TextColumn::make('account.name')->label('Account')->toggleable(),
                Tables\Columns\TextColumn::make('description')->searchable()->limit(50)->wrap(),
                Tables\Columns\TextColumn::make('reference')->searchable()->placeholder('—'),
                Tables\Columns\TextColumn::make('money_in')->label('Money in')->alignEnd()->formatStateUsing(fn ($state) => (float) $state ? Money::format($state, null) : ''),
                Tables\Columns\TextColumn::make('money_out')->label('Money out')->alignEnd()->formatStateUsing(fn ($state) => (float) $state ? Money::format($state, null) : ''),
                Tables\Columns\TextColumn::make('running_balance')->label('Balance')->alignEnd()->formatStateUsing(fn ($state) => $state === null ? '' : Money::format($state, null))->toggleable(),
                Tables\Columns\TextColumn::make('status')->badge()->color(fn ($state) => static::STATUS_COLOURS[$state] ?? 'gray'),
                Tables\Columns\TextColumn::make('journalEntryLine.journalEntry.number')->label('Matched to')->placeholder('—')
                    ->url(fn (Transaction $r) => $r->journalEntryLine ? JournalEntryResource::getUrl('view', ['record' => $r->journalEntryLine->journal_entry_id]) : null),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('account_id')->label('Account')
                    ->options(fn () => Account::query()->cashAccounts()->orderBy('code')->pluck('name', 'id')),
                Tables\Filters\SelectFilter::make('status')->options(['unreconciled' => 'Unreconciled', 'reconciled' => 'Reconciled', 'ignored' => 'Ignored'])
                    ->default('unreconciled'),
            ])
            ->actions([
                Tables\Actions\Action::make('match')->icon('heroicon-o-link')->color('success')
                    ->visible(fn (Transaction $r) => $r->status === Transaction::STATUS_UNRECONCILED && static::userCan('finance.manage'))
                    ->modalDescription(fn (Transaction $r) => "Statement: {$r->transaction_date->format('d M Y')} · {$r->description} · " . Money::format($r->amount()))
                    ->form(fn (Transaction $record) => [
                        Forms\Components\Select::make('line_id')->label('Ledger line')->required()->searchable()->options(static::matchOptions($record)),
                    ])
                    ->action(fn (Transaction $record, array $data) => static::run('Matched', fn ($s) => $s->match($record, JournalEntryLine::query()->with('journalEntry')->findOrFail($data['line_id'])))),
                Tables\Actions\Action::make('post')->label('Post entry')->icon('heroicon-o-plus-circle')
                    ->visible(fn (Transaction $r) => $r->status === Transaction::STATUS_UNRECONCILED && static::userCan('finance.post'))
                    ->modalDescription('For items on the statement that are not in the books yet (bank charges, interest, M-Pesa fees).')
                    ->form(fn (Transaction $record) => [
                        Forms\Components\Select::make('account_id')->label('Other account')->required()->searchable()
                            ->options(fn () => JournalEntryResource::accountOptions())
                            ->default(fn () => $record->amount() < 0 ? Account::query()->where('system_key', $record->account?->system_key === 'mpesa' ? 'mpesa_charges' : 'bank_charges')->value('id') : null),
                        Forms\Components\TextInput::make('description')->default($record->description)->required()->maxLength(255),
                    ])
                    ->action(fn (Transaction $record, array $data) => static::run('Entry posted and matched', fn ($s) => $s->createEntryFor($record, (int) $data['account_id'], $data['description']))),
                Tables\Actions\Action::make('unmatch')->icon('heroicon-o-link-slash')->color('gray')
                    ->visible(fn (Transaction $r) => $r->status !== Transaction::STATUS_UNRECONCILED && static::userCan('finance.manage'))
                    ->requiresConfirmation()
                    ->action(fn (Transaction $record) => static::run('Returned to unreconciled', fn ($s) => $s->unmatch($record))),
                Tables\Actions\Action::make('ignore')->icon('heroicon-o-eye-slash')->color('gray')
                    ->visible(fn (Transaction $r) => $r->status === Transaction::STATUS_UNRECONCILED && static::userCan('finance.manage'))
                    ->requiresConfirmation()
                    ->modalDescription('Use for statement lines that need no ledger entry (e.g. a bank error and its correction).')
                    ->action(fn (Transaction $record) => static::run('Ignored', fn ($s) => $s->ignore($record))),
                Tables\Actions\DeleteAction::make()->label('Delete line'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListTransactions::route('/')];
    }
}
