<?php

namespace Modules\Inventory\Filament\Widgets;

use Filament\Widgets\Widget;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\Models\Product;

class LowStockAlertsWidget extends Widget
{
    protected static string $view = 'inventory::filament.widgets.low-stock-alerts-widget';

    protected int | string | array $columnSpan = 'full';

    public function getViewData(): array
    {
        $lowStock = Product::with(['category', 'unit'])
            ->where('is_active', true)
            ->whereRaw('(
                SELECT COALESCE(SUM(quantity), 0)
                FROM stocks
                WHERE stocks.product_id = products.id
            ) < products.alert_quantity')
            ->get();

        return [
            'lowStock' => $lowStock,
        ];
    }
}
