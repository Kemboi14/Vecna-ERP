<?php

namespace Modules\Finance\Filament\Pages;

use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Modules\Core\Filament\Concerns\ChecksPageAccess;
use Modules\Finance\Filament\Concerns\RendersReport;
use Modules\Finance\Services\FinancialReportingService;

/**
 * Ledger-based aged receivables: customer sub-ledger lines on Accounts Receivable (and customer
 * deposits) aged by journal date, payments applied oldest first.
 */
class AgedReceivables extends Page
{
    use ChecksPageAccess, RendersReport;

    protected static ?string $navigationIcon = 'heroicon-o-user-group';
    protected static ?string $navigationGroup = 'Accounting';
    protected static ?string $navigationLabel = 'Aged receivables';
    protected static ?int $navigationSort = 45;
    protected static ?string $title = 'Aged receivables';
    protected static string $view = 'finance::filament.pages.report';

    protected static function requiredPermission(): string
    {
        return 'finance.view';
    }

    protected function kind(): string
    {
        return 'receivable';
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
        $aging = app(FinancialReportingService::class)->aging($this->kind(), $asOf);
        $keys = array_merge(array_keys($aging['buckets']), ['unapplied_credit', 'total']);

        $rows = array_map(fn ($r) => ['type' => 'row', 'cells' => array_merge([$r['code'], $r['name']], array_map(fn ($k) => $r[$k], $keys))], $aging['rows']);
        $rows[] = ['type' => 'total', 'cells' => array_merge(['', 'Total'], array_map(fn ($k) => $aging['totals'][$k], $keys))];

        $columns = [['label' => 'Code'], ['label' => $this->kind() === 'receivable' ? 'Customer' : 'Supplier']];

        foreach ($aging['buckets'] as $label) {
            $columns[] = ['label' => $label, 'align' => 'right', 'money' => true];
        }

        $columns[] = ['label' => 'Unapplied credit', 'align' => 'right', 'money' => true];
        $columns[] = ['label' => 'Total', 'align' => 'right', 'money' => true];

        $control = $this->kind() === 'receivable' ? 'Accounts Receivable + Customer Deposits' : 'Accounts Payable';

        return [
            'title' => static::$title,
            'subtitle' => 'As at ' . Carbon::parse($asOf)->format('d M Y') . '. Ledger-based: aged by journal date, payments applied to the oldest balance first.',
            'filename' => str(static::$title)->slug() . "-{$asOf}",
            'columns' => $columns,
            'rows' => $rows,
            'status' => $aging['reconciles']
                ? ['ok' => true, 'message' => "Agrees with the {$control} control balance (" . number_format($aging['control_balance'], 2) . ').']
                : ['ok' => false, 'message' => "Differs from the {$control} control balance " . number_format($aging['control_balance'], 2) . ' (lines posted without a party are shown as "Unassigned").'],
        ];
    }
}
