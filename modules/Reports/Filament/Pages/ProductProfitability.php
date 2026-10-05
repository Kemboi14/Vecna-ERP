<?php

namespace Modules\Reports\Filament\Pages;

use Filament\Actions\Action;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Pages\Page;
use Modules\Reports\Filament\Concerns\HasReportFilters;
use Modules\Reports\Services\ReportService;

class ProductProfitability extends Page implements HasForms
{
    use HasReportFilters, InteractsWithForms {
        HasReportFilters::form insteadof InteractsWithForms;
    }

    protected static ?string $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?string $navigationGroup = 'Reports';

    protected static ?int $navigationSort = 2;

    protected static ?string $title = 'Product profitability';

    protected static string $view = 'reports::filament.pages.product-profitability';

    protected const COLUMNS = ['SKU' => 'sku', 'Product' => 'name', 'Category' => 'category', 'Qty sold' => 'quantity', 'Net sales' => 'net', 'Cost' => 'cost', 'Gross profit' => 'profit', 'Margin %' => 'margin'];

    public function getViewData(): array
    {
        return ['rows' => app(ReportService::class)->productPerformance($this->from(), $this->to(), $this->branchId())];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('csv')->label('Export CSV')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->action(fn () => $this->download('product-profitability', ReportService::csv(
                    app(ReportService::class)->productPerformance($this->from(), $this->to(), $this->branchId()), self::COLUMNS,
                ))),
        ];
    }
}
