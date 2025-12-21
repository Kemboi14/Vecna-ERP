<?php

namespace Modules\POS\Filament\Resources\SaleResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Modules\POS\Filament\Resources\SaleResource;
use Filament\Pages\Concerns\ExposesTableToWidgets;

class ListSales extends ListRecords
{
    use ExposesTableToWidgets;
    
    protected static string $resource = SaleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('pos_terminal')
                ->label('Open POS Terminal')
                ->icon('heroicon-o-shopping-cart')
                ->color('success')
                ->url(fn (): string => route('filament.app.pages.pos')),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            // SaleResource\Widgets\SalesStatsWidget::class,
        ];
    }
}
