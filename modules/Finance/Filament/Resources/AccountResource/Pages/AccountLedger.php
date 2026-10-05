<?php

namespace Modules\Finance\Filament\Resources\AccountResource\Pages;

use Filament\Forms\Components\DatePicker;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;
use Modules\Finance\Filament\Concerns\RendersReport;
use Modules\Finance\Filament\Resources\AccountResource;
use Modules\Finance\Filament\Resources\JournalEntryResource;
use Modules\Finance\Services\FinancialReportingService;

/**
 * Account statement: opening balance, every posted line with running balance, closing balance.
 */
class AccountLedger extends Page
{
    use InteractsWithRecord, RendersReport {
        RendersReport::mount as protected mountReport;
    }

    protected static string $resource = AccountResource::class;
    protected static string $view = 'finance::filament.pages.report';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        abort_unless(AccountResource::canView($this->record), 403);
        $this->mountReport();
    }

    public function getTitle(): string|Htmlable
    {
        return "Ledger: {$this->record->full_name}";
    }

    protected function filterSchema(): array
    {
        return [
            DatePicker::make('from')->native(false)->displayFormat('d M Y')->required()->live(),
            DatePicker::make('to')->native(false)->displayFormat('d M Y')->required()->live(),
        ];
    }

    protected function defaultFilters(): array
    {
        $fyStart = app(FinancialReportingService::class)->financialYearStart();

        return ['from' => $fyStart->toDateString(), 'to' => today()->toDateString()];
    }

    public function report(): array
    {
        $from = $this->dateFilter('from', today()->startOfYear()->toDateString());
        $to = $this->dateFilter('to');
        $gl = app(FinancialReportingService::class)->generalLedger($this->record, $from, $to);

        $rows = [['type' => 'subtotal', 'cells' => [Carbon::parse($from)->format('d M Y'), '', '', 'Opening balance', null, null, $gl['opening_balance']]]];

        foreach ($gl['rows'] as $r) {
            $rows[] = [
                'type' => 'row',
                'cells' => [Carbon::parse($r['date'])->format('d M Y'), $r['number'], $r['reference'], $r['description'], $r['debit'] ?: null, $r['credit'] ?: null, $r['balance']],
                'url' => JournalEntryResource::getUrl('view', ['record' => $r['entry_id']]),
            ];
        }

        $rows[] = ['type' => 'total', 'cells' => [Carbon::parse($to)->format('d M Y'), '', '', 'Closing balance', $gl['total_debit'], $gl['total_credit'], $gl['closing_balance']]];

        return [
            'title' => $this->record->full_name,
            'subtitle' => Carbon::parse($from)->format('d M Y') . ' – ' . Carbon::parse($to)->format('d M Y') . ' · balance shown as ' . ($this->record->isDebitNormal() ? 'debit' : 'credit') . ' positive',
            'filename' => "ledger-{$this->record->code}-{$from}-to-{$to}",
            'columns' => [
                ['label' => 'Date'], ['label' => 'Entry'], ['label' => 'Reference'], ['label' => 'Description'],
                ['label' => 'Debit', 'align' => 'right', 'money' => true], ['label' => 'Credit', 'align' => 'right', 'money' => true],
                ['label' => 'Balance', 'align' => 'right', 'money' => true],
            ],
            'rows' => $rows,
        ];
    }
}
