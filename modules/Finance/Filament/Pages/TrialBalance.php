<?php

namespace Modules\Finance\Filament\Pages;

use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Modules\Core\Filament\Concerns\ChecksPageAccess;
use Modules\Finance\Filament\Concerns\RendersReport;
use Modules\Finance\Filament\Resources\AccountResource;
use Modules\Finance\Models\Account;
use Modules\Finance\Services\FinancialReportingService;

class TrialBalance extends Page
{
    use ChecksPageAccess, RendersReport;

    protected static ?string $navigationIcon = 'heroicon-o-scale';
    protected static ?string $navigationGroup = 'Accounting';
    protected static ?string $navigationLabel = 'Trial balance';
    protected static ?int $navigationSort = 40;
    protected static ?string $title = 'Trial balance';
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
        $tb = app(FinancialReportingService::class)->trialBalance($asOf);

        $rows = array_map(fn ($r) => [
            'type' => 'row',
            'cells' => [$r['code'], $r['name'], Account::TYPES[$r['type']] ?? $r['type'], $r['debit'] ?: null, $r['credit'] ?: null],
            'url' => AccountResource::getUrl('ledger', ['record' => $r['account_id']]),
        ], $tb['rows']);

        $rows[] = ['type' => 'total', 'cells' => ['', 'Total', '', $tb['total_debit'], $tb['total_credit']]];

        return [
            'title' => 'Trial balance',
            'subtitle' => 'As at ' . Carbon::parse($asOf)->format('d M Y'),
            'filename' => "trial-balance-{$asOf}",
            'columns' => [
                ['label' => 'Code'], ['label' => 'Account'], ['label' => 'Type'],
                ['label' => 'Debit', 'align' => 'right', 'money' => true],
                ['label' => 'Credit', 'align' => 'right', 'money' => true],
            ],
            'rows' => $rows,
            'status' => $tb['balanced']
                ? ['ok' => true, 'message' => 'Debits equal credits.']
                : ['ok' => false, 'message' => 'The trial balance does not balance: difference ' . number_format($tb['total_debit'] - $tb['total_credit'], 2) . '. Contact support.'],
        ];
    }
}
