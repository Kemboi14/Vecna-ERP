<?php

namespace Modules\Sales\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Sales\Services\CreditNoteService;
use Modules\Sales\Services\InvoiceService;
use Modules\Sales\Services\OrderService;
use Modules\Sales\Services\PaymentService;
use Modules\Sales\Services\QuotationService;
use Modules\Sales\Services\SalesPdf;
use Modules\Sales\Services\StatementService;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

class SalesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Services depend on tenant-scoped Ledger/Settings: rebuild per request/job and tenant switch.
        foreach ([InvoiceService::class, PaymentService::class, CreditNoteService::class, QuotationService::class,
            OrderService::class, StatementService::class, SalesPdf::class] as $service) {
            $this->app->scoped($service);
        }
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'sales');

        if (! $this->app->routesAreCached()) {
            Route::middleware(['web', InitializeTenancyByDomain::class, PreventAccessFromCentralDomains::class, 'auth'])
                ->prefix('app/sales/documents')
                ->name('sales.')
                ->group(__DIR__ . '/../Routes/tenant.php');
        }
    }
}
