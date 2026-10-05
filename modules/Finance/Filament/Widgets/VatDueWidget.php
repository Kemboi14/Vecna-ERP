<?php

namespace Modules\Finance\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Carbon;
use Modules\Core\Services\Settings;
use Modules\Core\Support\Money;
use Modules\Finance\Filament\Pages\VatReturn;
use Modules\Finance\Services\KraVatReportingService;

/** VAT due by the 20th of this month (last month's return) and VAT building up this month. */
class VatDueWidget extends StatsOverviewWidget
{
    use VisibleToFinance;

    protected static ?int $sort = 12;
    protected ?string $heading = 'VAT';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && tenancy()->initialized && \Modules\Core\Support\Plan::allows('finance') && $user->can('finance.view')
            && (bool) app(Settings::class)->get('company.vat_registered', true);
    }

    protected function getStats(): array
    {
        $vat = app(KraVatReportingService::class);
        $previous = $vat->vatReturn(today()->subMonthNoOverflow()->format('Y-m'));
        $current = $vat->vatReturn(today()->format('Y-m'));
        $due = Carbon::parse($previous['due_date']);

        $dueStat = Stat::make('VAT due ' . $due->format('d M') . ' (' . $previous['period_label'] . ')', Money::format($previous['vat_payable']))
            ->url(VatReturn::getUrl());

        if ($previous['status'] === 'filed') {
            $dueStat->description('Filed: ' . $previous['filed_reference'])->color('success');
        } elseif ($previous['is_overdue']) {
            $dueStat->description('Overdue — file and pay on iTax now')->color('danger');
        } else {
            $days = (int) today()->diffInDays($due, false);
            $dueStat->description($days >= 0 ? "Not filed · {$days} day(s) left" : 'Not filed')->color($days <= 5 ? 'warning' : null);
        }

        return [
            $dueStat,
            Stat::make('Output VAT this month', Money::format($current['output_vat']))->description('Input VAT ' . Money::format($current['input_vat'])),
            Stat::make('Net VAT this month so far', Money::format($current['net_vat']))
                ->description($current['net_vat'] < 0 ? 'Credit to carry forward' : 'Payable by ' . Carbon::parse($current['due_date'])->format('d M Y')),
        ];
    }
}
