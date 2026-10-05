<?php

namespace Modules\Purchasing\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Purchasing\Services\BillService;
use Modules\Purchasing\Services\GoodsReceiptService;
use Modules\Purchasing\Services\PurchaseOrderService;
use Modules\Purchasing\Services\PurchasingPdf;
use Modules\Purchasing\Services\SupplierAgingService;
use Modules\Purchasing\Services\SupplierPaymentService;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

/**
 * Procure-to-pay: purchase orders, goods received, supplier bills and payments.
 * Tenant migrations live in Database/Migrations and are run from config('tenancy.migration_paths').
 */
class PurchasingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Scoped: services hold tenant-specific dependencies (ledger cache, settings).
        $this->app->scoped(PurchaseOrderService::class);
        $this->app->scoped(GoodsReceiptService::class);
        $this->app->scoped(BillService::class);
        $this->app->scoped(SupplierPaymentService::class);
        $this->app->scoped(SupplierAgingService::class);
        $this->app->scoped(PurchasingPdf::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'purchasing');

        if (! $this->app->routesAreCached()) {
            Route::middleware(['web', InitializeTenancyByDomain::class, PreventAccessFromCentralDomains::class, 'auth'])
                ->prefix('app/purchasing')
                ->name('purchasing.')
                ->group(__DIR__ . '/../Routes/tenant.php');
        }
    }
}
