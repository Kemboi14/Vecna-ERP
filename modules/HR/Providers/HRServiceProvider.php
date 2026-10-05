<?php

namespace Modules\HR\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\HR\Services\EmployeeService;
use Modules\HR\Services\KenyaPayrollCalculator;
use Modules\HR\Services\LeaveService;
use Modules\HR\Services\PayrollService;
use Modules\HR\Services\PayslipService;
use Modules\HR\Services\StatutoryReportService;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

/**
 * HR & Payroll. Migrations are run per tenant via config('tenancy.migration_paths');
 * polymorphic aliases (employee, payroll_run) are registered globally in AppServiceProvider.
 */
class HRServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(KenyaPayrollCalculator::class);
        // Scoped: they depend on tenant-scoped services (Settings, Ledger, PostingService).
        $this->app->scoped(EmployeeService::class);
        $this->app->scoped(LeaveService::class);
        $this->app->scoped(PayrollService::class);
        $this->app->scoped(PayslipService::class);
        $this->app->scoped(StatutoryReportService::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'hr');

        if (! $this->app->routesAreCached()) {
            Route::middleware(['web', InitializeTenancyByDomain::class, PreventAccessFromCentralDomains::class, 'auth'])
                ->prefix('app/hr')
                ->name('hr.')
                ->group(__DIR__ . '/../Routes/tenant.php');
        }
    }
}
