<?php

namespace Modules\Finance\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Modules\Core\Support\Money;
use Modules\Finance\Services\FinancialReportingService;

/** Balances of cash on hand, bank and M-Pesa accounts today. */
class CashPositionWidget extends StatsOverviewWidget
{
    use VisibleToFinance;

    protected static ?int $sort = 10;
    protected ?string $heading = 'Cash position';

    protected function getStats(): array
    {
        $position = app(FinancialReportingService::class)->cashPosition();
        $stats = [Stat::make('Total cash & bank', Money::format($position['total']))->color($position['total'] < 0 ? 'danger' : 'success')];

        foreach ($position['rows'] as $row) {
            if ($row['balance'] == 0.0 && ! in_array($row['code'], ['1110', '1130', '1140'], true)) {
                continue; // hide empty secondary accounts
            }

            $stats[] = Stat::make($row['name'], Money::format($row['balance']))
                ->color($row['balance'] < 0 ? 'danger' : null)
                ->description($row['balance'] < 0 ? 'Overdrawn: check for unrecorded receipts' : null);
        }

        return $stats;
    }
}
