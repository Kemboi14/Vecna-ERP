<?php

namespace Modules\Reports\Filament\Pages;

use Filament\Actions\Action;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Pages\Page;
use Modules\Reports\Filament\Concerns\HasReportFilters;
use Modules\Reports\Services\ReportService;

class SalesReport extends Page implements HasForms
{
    use HasReportFilters, InteractsWithForms {
        HasReportFilters::form insteadof InteractsWithForms;
    }

    protected static ?string $navigationIcon = 'heroicon-o-presentation-chart-line';

    protected static ?string $navigationGroup = 'Reports';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'Sales summary';

    protected static string $view = 'reports::filament.pages.sales-report';

    public function getViewData(): array
    {
        $service = app(ReportService::class);

        return [
            'summary' => $service->salesSummary($this->from(), $this->to(), $this->branchId()),
            'customers' => $service->topCustomers($this->from(), $this->to(), $this->branchId(), 10),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('csv')->label('Export daily CSV')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->action(fn () => $this->download('sales-by-day', ReportService::csv(
                    app(ReportService::class)->salesSummary($this->from(), $this->to(), $this->branchId())['by_day'],
                    ['Date' => 'day', 'Documents' => 'documents', 'Net sales' => 'net', 'VAT' => 'vat', 'Gross' => 'gross', 'Cost' => 'cost', 'Gross profit' => 'profit', 'Margin %' => 'margin'],
                ))),
        ];
    }
}
