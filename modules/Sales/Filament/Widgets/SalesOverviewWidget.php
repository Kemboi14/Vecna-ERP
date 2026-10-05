<?php

namespace Modules\Sales\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Modules\Core\Support\Money;
use Modules\Core\Support\Plan;
use Modules\Sales\Filament\Resources\InvoiceResource;
use Modules\Sales\Models\CreditNote;
use Modules\Sales\Models\Invoice;

/**
 * Dashboard: sales this month, overdue invoices and outstanding receivables.
 */
class SalesOverviewWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 10;

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('sales.view') && Plan::allows('sales');
    }

    protected function getStats(): array
    {
        $start = today()->startOfMonth();
        $invoiced = (float) Invoice::query()->posted()->whereDate('issue_date', '>=', $start)->sum('subtotal');
        $credited = (float) CreditNote::query()->where('status', CreditNote::STATUS_ISSUED)->whereDate('credit_date', '>=', $start)->sum('subtotal');
        $count = Invoice::query()->posted()->whereDate('issue_date', '>=', $start)->count();

        $overdue = Invoice::query()->overdue();
        $overdueCount = (clone $overdue)->count();
        $overdueAmount = (float) (clone $overdue)->sum('balance_due');
        $outstanding = (float) Invoice::query()->open()->sum('balance_due');

        return [
            Stat::make('Sales this month (excl. VAT)', Money::format($invoiced - $credited))
                ->description("{$count} invoices" . ($credited > 0 ? ' · ' . Money::format($credited) . ' credited' : ''))
                ->icon('heroicon-o-arrow-trending-up')
                ->color('success'),
            Stat::make('Invoices overdue', (string) $overdueCount)
                ->description(Money::format($overdueAmount) . ' past due')
                ->icon('heroicon-o-exclamation-triangle')
                ->color($overdueCount > 0 ? 'danger' : 'gray')
                ->url(InvoiceResource::getUrl('index', ['tableFilters' => ['overdue' => ['isActive' => true]]])),
            Stat::make('Outstanding receivables', Money::format($outstanding))
                ->description('Open invoice balances')
                ->icon('heroicon-o-banknotes')
                ->color('warning'),
        ];
    }
}
