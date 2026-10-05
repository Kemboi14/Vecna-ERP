<?php

namespace Modules\Finance\Filament\Pages;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Modules\Core\Filament\Concerns\ChecksPageAccess;
use Modules\Finance\Filament\Concerns\RendersReport;
use Modules\Finance\Filament\Resources\JournalEntryResource;
use Modules\Finance\Models\Account;
use Modules\Finance\Services\BankReconciliationService;

/**
 * Reconciliation statement for a bank / M-Pesa account: ledger vs statement balance and the
 * items that explain the difference. Matching is done on the "Bank statement lines" screen.
 */
class BankReconciliation extends Page
{
    use ChecksPageAccess, RendersReport;

    protected static ?string $navigationIcon = 'heroicon-o-check-circle';
    protected static ?string $navigationGroup = 'Accounting';
    protected static ?string $navigationLabel = 'Bank reconciliation';
    protected static ?int $navigationSort = 51;
    protected static ?string $title = 'Bank reconciliation';
    protected static string $view = 'finance::filament.pages.report';

    protected static function requiredPermission(): string
    {
        return 'finance.view';
    }

    protected function filterSchema(): array
    {
        return [
            Select::make('account_id')->label('Account')->required()->selectablePlaceholder(false)
                ->options(fn () => Account::query()->cashAccounts()->orderBy('code')->pluck('name', 'id'))->live()->columnSpan(2),
            DatePicker::make('as_of')->label('As at')->native(false)->displayFormat('d M Y')->required()->live(),
        ];
    }

    protected function defaultFilters(): array
    {
        return [
            'account_id' => Account::query()->where('system_key', 'bank')->value('id') ?? Account::query()->cashAccounts()->value('id'),
            'as_of' => today()->toDateString(),
        ];
    }

    public function report(): array
    {
        $account = Account::query()->find($this->filter('account_id'));
        $asOf = $this->dateFilter('as_of');

        if (! $account) {
            return ['title' => 'Bank reconciliation', 'subtitle' => 'Choose an account', 'columns' => [['label' => 'Item']], 'rows' => []];
        }

        $s = app(BankReconciliationService::class)->summary($account, $asOf);
        $rows = [
            ['type' => 'subtotal', 'cells' => ['', 'Balance per statement', null, $s['statement_balance']]],
            ['type' => 'heading', 'cells' => ['', 'Add: receipts in the books not yet on the statement']],
        ];

        foreach ($s['unreconciled_ledger']->filter(fn ($l) => $l->amount() > 0) as $line) {
            $rows[] = ['type' => 'row', 'cells' => [$line->journalEntry->entry_date->format('d M Y'), $line->journalEntry->number . ' ' . ($line->description ?: $line->journalEntry->description), $line->journalEntry->reference, $line->amount()],
                'url' => JournalEntryResource::getUrl('view', ['record' => $line->journal_entry_id])];
        }

        $rows[] = ['type' => 'heading', 'cells' => ['', 'Less: payments in the books not yet on the statement']];

        foreach ($s['unreconciled_ledger']->filter(fn ($l) => $l->amount() < 0) as $line) {
            $rows[] = ['type' => 'row', 'cells' => [$line->journalEntry->entry_date->format('d M Y'), $line->journalEntry->number . ' ' . ($line->description ?: $line->journalEntry->description), $line->journalEntry->reference, $line->amount()],
                'url' => JournalEntryResource::getUrl('view', ['record' => $line->journal_entry_id])];
        }

        $rows[] = ['type' => 'heading', 'cells' => ['', 'Less: statement items not yet recorded in the books']];

        foreach ($s['unreconciled_statement'] as $t) {
            $rows[] = ['type' => 'row', 'cells' => [$t->transaction_date->format('d M Y'), $t->description, $t->reference, -$t->amount()]];
        }

        $rows[] = ['type' => 'subtotal', 'cells' => ['', 'Adjusted statement balance', null, $s['adjusted_statement_balance']]];
        $rows[] = ['type' => 'total', 'cells' => ['', 'Balance per ledger', null, $s['ledger_balance']]];

        return [
            'title' => "Bank reconciliation: {$account->name}",
            'subtitle' => 'As at ' . Carbon::parse($asOf)->format('d M Y'),
            'filename' => "reconciliation-{$account->code}-{$asOf}",
            'columns' => [['label' => 'Date'], ['label' => 'Item'], ['label' => 'Reference'], ['label' => 'Amount', 'align' => 'right', 'money' => true]],
            'rows' => $rows,
            'summary' => [
                ['label' => 'Ledger balance', 'value' => $s['ledger_balance'], 'money' => true],
                ['label' => 'Statement balance', 'value' => $s['statement_balance'], 'money' => true],
                ['label' => 'Unmatched statement lines', 'value' => (string) $s['unreconciled_statement']->count()],
                ['label' => 'Unmatched ledger lines', 'value' => (string) $s['unreconciled_ledger']->count()],
            ],
            'warnings' => $s['statement_has_balances'] ? [] : ['The imported statement has no balance column; the statement balance is the sum of imported lines.'],
            'status' => $s['reconciled']
                ? ['ok' => true, 'message' => 'Reconciled: the adjusted statement balance equals the ledger balance.']
                : ['ok' => false, 'message' => 'Unexplained difference of ' . number_format($s['difference'], 2) . '. Check for missing statement lines or wrong amounts.'],
        ];
    }
}
