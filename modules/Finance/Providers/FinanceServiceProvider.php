<?php

namespace Modules\Finance\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Finance\Observers\AuditObserver;
use Modules\Finance\Services\AuditService;
use Modules\Finance\Services\BankReconciliationService;
use Modules\Finance\Services\ExpenseService;
use Modules\Finance\Services\FinancialReportingService;
use Modules\Finance\Services\JournalService;
use Modules\Finance\Services\KraVatReportingService;
use Modules\Finance\Services\Ledger;
use Modules\Finance\Services\MpesaReconciliationService;
use Modules\Finance\Services\PostingService;
use Modules\Finance\Services\VatCalculationService;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

class FinanceServiceProvider extends ServiceProvider
{
    /**
     * Financial documents whose create/update/delete events go to the audit log.
     * Other modules add their documents through the 'vecna.audited_models' config key.
     */
    public const AUDITED = [
        \Modules\Finance\Models\Expense::class,
        \Modules\Finance\Models\Account::class,
        \Modules\Finance\Models\MpesaTransaction::class,
        \Modules\Finance\Models\JournalEntry::class,
        \Modules\Finance\Models\ExpenseCategory::class,
    ];

    public function register(): void
    {
        // Ledger caches tenant accounts: scoped so it is rebuilt per request/job and per tenant switch.
        $this->app->scoped(Ledger::class);
        $this->app->scoped(PostingService::class);
        $this->app->scoped(ExpenseService::class);
        $this->app->scoped(FinancialReportingService::class);
        $this->app->scoped(KraVatReportingService::class);
        $this->app->scoped(MpesaReconciliationService::class);
        $this->app->scoped(JournalService::class);
        $this->app->scoped(BankReconciliationService::class);
        $this->app->singleton(VatCalculationService::class);
        $this->app->singleton(AuditService::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'finance');

        // Public M-Pesa C2B callbacks: stateless 'api' stack (no session/CSRF/auth) on tenant domains.
        if (! $this->app->routesAreCached()) {
            Route::middleware(['api', InitializeTenancyByDomain::class, PreventAccessFromCentralDomains::class])
                ->group(__DIR__ . '/../Routes/tenant.php');
        }

        foreach (array_merge(self::AUDITED, config('vecna.audited_models', [])) as $model) {
            if (class_exists($model)) {
                $model::observe(AuditObserver::class);
            }
        }
    }
}
