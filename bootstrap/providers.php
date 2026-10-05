<?php

return [
    App\Providers\AppServiceProvider::class,
    App\Providers\TenancyServiceProvider::class,
    App\Providers\Filament\AdminPanelProvider::class,
    App\Providers\Filament\AppPanelProvider::class,
    Modules\Core\Providers\CoreServiceProvider::class,
    Modules\Inventory\Providers\InventoryServiceProvider::class,
    Modules\Finance\Providers\FinanceServiceProvider::class,
    Modules\CRM\Providers\CRMServiceProvider::class,
    Modules\Purchasing\Providers\PurchasingServiceProvider::class,
    Modules\Sales\Providers\SalesServiceProvider::class,
    Modules\POS\Providers\POSServiceProvider::class,
    Modules\HR\Providers\HRServiceProvider::class,
    Modules\Assets\Providers\AssetsServiceProvider::class,
    Modules\Reports\Providers\ReportsServiceProvider::class,
];
