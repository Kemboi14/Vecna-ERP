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
use Modules\Finance\Services\FinancialReportingService;

class GeneralLedger extends Page
{
    use ChecksPageAccess, RendersReport;

    protected static ?string $navigationIcon = 'heroicon-o-book-open';
    protected static ?string $navigationGroup = 'Accounting';
    protected static ?string $navigationLabel = 'General ledger';
    protected static ?int $navigationSort = 44;
    protected static ?string $title = 'General ledger';
    protected static string $view = 'finance::filament.pages.report';

    protected static function requiredPermission(): string
    {
        return 'finance.view';
    }

    protected function filterSchema(): array
    {
        return [
            DatePicker::make('from')->native(false)->displayFormat('d M Y')->required()->live(),
            DatePicker::make('to')->native(false)->displayFormat('d M Y')->required()->live(),
            Select::make('account_id')->label('Account (optional)')->placeholder('All accounts')
                ->options(fn () => Account::query()->where('is_postable', true)->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => $a->full_name]))
                ->searchable()->live()->columnSpan(2),
        ];
    }

    protected function defaultFilters(): array
    {
        return ['from' => today()->startOfMonth()->toDateString(), 'to' => today()->toDateString(), 'account_id' => null];
    }

    public function report(): array
    {
        $from = $this->dateFilter('from', today()->startOfMonth()->toDateString());
        $to = $this->dateFilter('to');
        $reports = app(FinancialReportingService::class);
        $period = Carbon::parse($from)->format('d M Y') . ' – ' . Carbon::parse($to)->format('d M Y');
        $account = $this->filter('account_id') ? Account::query()->find($this->filter('account_id')) : null;

        if ($account) {
            $gl = $reports->generalLedger($account, $from, $to);
            $rows = [['type' => 'subtotal', 'cells' => [Carbon::parse($from)->format('d M Y'), '', '', 'Opening balance', null, null, $gl['opening_balance']]]];

            foreach ($gl['rows'] as $r) {
                $rows[] = [
                    'type' => 'row',
                    'cells' => [Carbon::parse($r['date'])->format('d M Y'), $r['number'], $r['reference'], $r['description'], $r['debit'] ?: null, $r['credit'] ?: null, $r['balance']],
                    'url' => JournalEntryResource::getUrl('view', ['record' => $r['entry_id']]),
                ];
            }

            $rows[] = ['type' => 'total', 'cells' => ['', '', '', 'Closing balance', $gl['total_debit'], $gl['total_credit'], $gl['closing_balance']]];

            return [
                'title' => "General ledger: {$account->full_name}",
                'subtitle' => $period . ' (balance in the account\'s normal direction)',
                'filename' => "ledger-{$account->code}-{$from}-to-{$to}",
                'columns' => [
                    ['label' => 'Date'], ['label' => 'Entry'], ['label' => 'Reference'], ['label' => 'Description'],
                    ['label' => 'Debit', 'align' => 'right', 'money' => true], ['label' => 'Credit', 'align' => 'right', 'money' => true],
                    ['label' => 'Balance', 'align' => 'right', 'money' => true],
                ],
                'rows' => $rows,
            ];
        }

        $lines = $reports->journalLines($from, $to);
        $rows = array_map(fn ($r) => ['type' => 'row', 'cells' => [
            Carbon::parse($r['date'])->format('d M Y'), $r['number'], $r['reference'], "{$r['account_code']} {$r['account_name']}", $r['description'], $r['debit'] ?: null, $r['credit'] ?: null,
        ]], $lines);
        $rows[] = ['type' => 'total', 'cells' => ['', '', '', '', 'Total', array_sum(array_column($lines, 'debit')), array_sum(array_column($lines, 'credit'))]];

        return [
            'title' => 'General ledger',
            'subtitle' => $period . ' — all accounts',
            'filename' => "general-ledger-{$from}-to-{$to}",
            'columns' => [
                ['label' => 'Date'], ['label' => 'Entry'], ['label' => 'Reference'], ['label' => 'Account'], ['label' => 'Description'],
                ['label' => 'Debit', 'align' => 'right', 'money' => true], ['label' => 'Credit', 'align' => 'right', 'money' => true],
            ],
            'rows' => $rows,
        ];
    }
}
