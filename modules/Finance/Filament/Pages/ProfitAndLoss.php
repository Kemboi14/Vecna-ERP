<?php

namespace Modules\Finance\Filament\Pages;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Modules\Core\Filament\Concerns\ChecksPageAccess;
use Modules\Finance\Filament\Concerns\RendersReport;
use Modules\Finance\Filament\Resources\AccountResource;
use Modules\Finance\Services\FinancialReportingService;

class ProfitAndLoss extends Page
{
    use ChecksPageAccess, RendersReport;

    protected static ?string $navigationIcon = 'heroicon-o-presentation-chart-line';
    protected static ?string $navigationGroup = 'Accounting';
    protected static ?string $navigationLabel = 'Profit & loss';
    protected static ?int $navigationSort = 41;
    protected static ?string $title = 'Profit and loss';
    protected static string $view = 'finance::filament.pages.report';

    protected static function requiredPermission(): string
    {
        return 'finance.view';
    }

    protected function filterSchema(): array
    {
        return [
            DatePicker::make('from')->label('From')->native(false)->displayFormat('d M Y')->required()->live(),
            DatePicker::make('to')->label('To')->native(false)->displayFormat('d M Y')->required()->live(),
            Toggle::make('compare')->label('Compare with previous period')->inline(false)->live(),
        ];
    }

    protected function defaultFilters(): array
    {
        return ['from' => today()->startOfMonth()->toDateString(), 'to' => today()->toDateString(), 'compare' => true];
    }

    public function report(): array
    {
        $from = $this->dateFilter('from', today()->startOfMonth()->toDateString());
        $to = $this->dateFilter('to');
        $compare = (bool) $this->filter('compare', true);
        $cmp = app(FinancialReportingService::class)->profitAndLossComparison($from, $to);
        $cur = $cmp['current'];
        $prev = $cmp['previous'];

        $rows = [];
        $section = function (string $key, string $heading, string $totalLabel, float $curTotal, float $prevTotal) use (&$rows, $cur, $prev, $compare) {
            $rows[] = ['type' => 'heading', 'cells' => ['', $heading]];
            $prevByAccount = collect($prev['sections'][$key])->keyBy('account_id');
            $curByAccount = collect($cur['sections'][$key])->keyBy('account_id');
            $accounts = $curByAccount->union($compare ? $prevByAccount : collect())->sortBy('code');

            foreach ($accounts as $id => $acc) {
                $rows[] = [
                    'type' => 'row',
                    'cells' => [$acc['code'], $acc['name'], $curByAccount[$id]['amount'] ?? 0.0, $compare ? ($prevByAccount[$id]['amount'] ?? 0.0) : null],
                    'url' => AccountResource::getUrl('ledger', ['record' => $id]),
                ];
            }

            $rows[] = ['type' => 'subtotal', 'cells' => ['', $totalLabel, $curTotal, $compare ? $prevTotal : null]];
        };

        $section('revenue', 'Revenue', 'Total revenue', $cur['total_revenue'], $prev['total_revenue']);
        $section('cost_of_sales', 'Cost of sales', 'Total cost of sales', $cur['total_cost_of_sales'], $prev['total_cost_of_sales']);
        $rows[] = ['type' => 'total', 'cells' => ['', 'Gross profit (' . $cur['gross_margin'] . '%)', $cur['gross_profit'], $compare ? $prev['gross_profit'] : null]];
        $section('operating_expenses', 'Operating expenses', 'Total operating expenses', $cur['total_operating_expenses'], $prev['total_operating_expenses']);
        $rows[] = ['type' => 'subtotal', 'cells' => ['', 'Operating profit', $cur['operating_profit'], $compare ? $prev['operating_profit'] : null]];

        if ($cur['sections']['other_expenses'] || ($compare && $prev['sections']['other_expenses'])) {
            $section('other_expenses', 'Other expenses', 'Total other expenses', $cur['total_other_expenses'], $prev['total_other_expenses']);
        }

        $rows[] = ['type' => 'total', 'cells' => ['', 'Net profit / (loss)', $cur['net_profit'], $compare ? $prev['net_profit'] : null]];

        $period = fn ($a, $b) => Carbon::parse($a)->format('d M Y') . ' – ' . Carbon::parse($b)->format('d M Y');

        $columns = [['label' => 'Code'], ['label' => 'Account'], ['label' => $period($from, $to), 'align' => 'right', 'money' => true]];

        if ($compare) {
            $columns[] = ['label' => $period($cmp['previous_from'], $cmp['previous_to']), 'align' => 'right', 'money' => true];
        }

        return [
            'title' => 'Profit and loss',
            'subtitle' => $period($from, $to) . ($compare ? ' compared with ' . $period($cmp['previous_from'], $cmp['previous_to']) : ''),
            'filename' => "profit-and-loss-{$from}-to-{$to}",
            'columns' => $columns,
            'rows' => $rows,
            'summary' => [
                ['label' => 'Revenue', 'value' => $cur['total_revenue'], 'money' => true],
                ['label' => 'Gross profit', 'value' => $cur['gross_profit'], 'money' => true],
                ['label' => 'Net profit', 'value' => $cur['net_profit'], 'money' => true],
                ['label' => 'Net margin', 'value' => $cur['net_margin'] . '%'],
            ],
        ];
    }
}
