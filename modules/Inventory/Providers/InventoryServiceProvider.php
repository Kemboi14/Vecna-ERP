<?php

namespace Modules\Inventory\Providers;

use Illuminate\Support\ServiceProvider;

class InventoryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'inventory');

        \Modules\Inventory\Models\Stock::observe(\Modules\Inventory\Observers\StockObserver::class);
        \Modules\POS\Models\Sale::observe(\Modules\Inventory\Observers\SaleObserver::class);
        \Modules\Purchasing\Models\GoodsReceived::observe(\Modules\Inventory\Observers\GoodsReceivedObserver::class);
    }
}
