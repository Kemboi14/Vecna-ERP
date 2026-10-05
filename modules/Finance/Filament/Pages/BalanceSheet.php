<?php

namespace Modules\Finance\Filament\Pages;

use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Modules\Core\Filament\Concerns\ChecksPageAccess;
use Modules\Finance\Filament\Concerns\RendersReport;
use Modules\Finance\Filament\Resources\AccountResource;
use Modules\Finance\Services\FinancialReportingService;

class BalanceSheet extends Page
{
    use ChecksPageAccess, RendersReport;

    protected static ?string $navigationIcon = 'heroicon-o-building-library';
    protected static ?string $navigationGroup = 'Accounting';
    protected static ?string $navigationLabel = 'Balance sheet';
    protected static ?int $navigationSort = 42;
    protected static ?string $title = 'Balance sheet';
    protected static string $view = 'finance::filament.pages.report';

    protected static function requiredPermission(): string
    {
        return 'finance.view';
    }

    protected function filterSchema(): array
    {
        return [DatePicker::make('as_of')->label('As at')->native(false)->displayFormat('d M Y')->required()->live()];
    }

    protected function defaultFilters(): array
    {
        return ['as_of' => today()->toDateString()];
    }

    public function report(): array
    {
        $asOf = $this->dateFilter('as_of');
        $bs = app(FinancialReportingService::class)->balanceSheet($asOf);
        $rows = [];

        $section = function (string $key, string $heading, string $totalLabel, float $total) use (&$rows, $bs) {
            $rows[] = ['type' => 'heading', 'cells' => ['', $heading]];

            foreach ($bs['sections'][$key] as $r) {
                $rows[] = ['type' => 'row', 'cells' => [$r['code'], $r['name'], $r['amount']], 'url' => $r['account_id'] ? AccountResource::getUrl('ledger', ['record' => $r['account_id']]) : null];
            }

            $rows[] = ['type' => 'subtotal', 'cells' => ['', $totalLabel, $total]];
        };

        $section('asset', 'Assets', 'Total assets', $bs['total_assets']);
        $section('liability', 'Liabilities', 'Total liabilities', $bs['total_liabilities']);
        $section('equity', 'Equity', 'Total equity', $bs['total_equity']);
        $rows[] = ['type' => 'total', 'cells' => ['', 'Total liabilities and equity', $bs['total_liabilities_and_equity']]];

        return [
            'title' => 'Balance sheet',
            'subtitle' => 'As at ' . Carbon::parse($asOf)->format('d M Y') . ' (financial year from ' . Carbon::parse($bs['financial_year_start'])->format('d M Y') . ')',
            'filename' => "balance-sheet-{$asOf}",
            'columns' => [['label' => 'Code'], ['label' => 'Account'], ['label' => 'Amount', 'align' => 'right', 'money' => true]],
            'rows' => $rows,
            'status' => $bs['balanced']
                ? ['ok' => true, 'message' => 'Assets = Liabilities + Equity.']
                : ['ok' => false, 'message' => 'Out of balance by ' . number_format($bs['total_assets'] - $bs['total_liabilities_and_equity'], 2) . '.'],
        ];
    }
}
