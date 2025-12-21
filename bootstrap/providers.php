<?php

return [
    App\Providers\AppServiceProvider::class,
    App\Providers\Filament\AdminPanelProvider::class,
    App\Providers\Filament\AppPanelProvider::class,
    App\Providers\TenancyServiceProvider::class,
    App\Providers\SubscriptionAuthServiceProvider::class,
    Modules\Core\Providers\CoreServiceProvider::class,
    Modules\Inventory\Providers\InventoryServiceProvider::class,
    Modules\POS\Providers\POSServiceProvider::class,
    Modules\Finance\Providers\FinanceServiceProvider::class,
];
