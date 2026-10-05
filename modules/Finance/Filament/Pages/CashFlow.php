<?php

namespace Modules\Finance\Filament\Pages;

use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Modules\Core\Filament\Concerns\ChecksPageAccess;
use Modules\Finance\Filament\Concerns\RendersReport;
use Modules\Finance\Filament\Resources\AccountResource;
use Modules\Finance\Services\FinancialReportingService;

class CashFlow extends Page
{
    use ChecksPageAccess, RendersReport;

    protected static ?string $navigationIcon = 'heroicon-o-arrows-right-left';
    protected static ?string $navigationGroup = 'Accounting';
    protected static ?string $navigationLabel = 'Cash flow';
    protected static ?int $navigationSort = 43;
    protected static ?string $title = 'Cash flow summary';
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
        ];
    }

    protected function defaultFilters(): array
    {
        return ['from' => today()->startOfMonth()->toDateString(), 'to' => today()->toDateString()];
    }

    public function report(): array
    {
        $from = $this->dateFilter('from', today()->startOfMonth()->toDateString());
        $to = $this->dateFilter('to');
        $cf = app(FinancialReportingService::class)->cashFlow($from, $to);

        $rows = [['type' => 'subtotal', 'cells' => ['', 'Cash and cash equivalents at ' . Carbon::parse($from)->format('d M Y'), $cf['opening_cash']]]];

        foreach (['operating' => 'Operating activities', 'investing' => 'Investing activities', 'financing' => 'Financing activities'] as $key => $label) {
            $rows[] = ['type' => 'heading', 'cells' => ['', $label]];

            foreach ($cf['sections'][$key] as $r) {
                $rows[] = ['type' => 'row', 'cells' => [$r['code'], $r['name'], $r['amount']], 'url' => AccountResource::getUrl('ledger', ['record' => $r['account_id']])];
            }

            $rows[] = ['type' => 'subtotal', 'cells' => ['', "Net cash from {$key} activities", $cf["net_{$key}"]]];
        }

        $rows[] = ['type' => 'subtotal', 'cells' => ['', 'Net change in cash', $cf['net_change']]];
        $rows[] = ['type' => 'total', 'cells' => ['', 'Cash and cash equivalents at ' . Carbon::parse($to)->format('d M Y'), $cf['closing_cash']]];

        return [
            'title' => 'Cash flow summary (direct method)',
            'subtitle' => Carbon::parse($from)->format('d M Y') . ' – ' . Carbon::parse($to)->format('d M Y') . '. Lines show the account on the other side of each cash movement; transfers between cash accounts are excluded.',
            'filename' => "cash-flow-{$from}-to-{$to}",
            'columns' => [['label' => 'Code'], ['label' => 'Counter-account'], ['label' => 'Amount', 'align' => 'right', 'money' => true]],
            'rows' => $rows,
            'status' => $cf['reconciles'] ? null : ['ok' => false, 'message' => 'Opening cash plus net movement does not equal closing cash.'],
        ];
    }
}
