<?php

namespace Modules\Finance\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Finance\Services\MpesaReconciliationService;
use Modules\Finance\Services\VatCalculationService;
use Modules\Finance\Services\KraVatReportingService;
use Modules\Finance\Services\FinancialReportingService;
use Modules\Finance\Services\AuditService;

class FinanceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(MpesaReconciliationService::class);
        $this->app->singleton(VatCalculationService::class);
        $this->app->singleton(KraVatReportingService::class);
        $this->app->singleton(FinancialReportingService::class);
        $this->app->singleton(AuditService::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');

        // Register audit observer for all financial models
        $auditObserver = \Modules\Finance\Observers\AuditObserver::class;
        
        \Modules\Finance\Models\JournalEntry::observe($auditObserver);
        \Modules\Finance\Models\JournalEntryLine::observe($auditObserver);
        \Modules\Finance\Models\Invoice::observe($auditObserver);
        \Modules\Finance\Models\InvoiceItem::observe($auditObserver);
        \Modules\Finance\Models\Expense::observe($auditObserver);
        \Modules\Finance\Models\VatTransaction::observe($auditObserver);
        \Modules\Finance\Models\MpesaTransaction::observe($auditObserver);
        \Modules\Finance\Models\Receipt::observe($auditObserver);
        
        // Register specific observers
        \Modules\Finance\Models\Expense::observe(\Modules\Finance\Observers\ExpenseObserver::class);
        \Modules\POS\Models\Sale::observe(\Modules\Finance\Observers\SaleObserver::class);
        \Modules\Finance\Models\MpesaTransaction::observe(\Modules\Finance\Observers\MpesaTransactionObserver::class);
        \Modules\Finance\Models\JournalEntryLine::observe(\Modules\Finance\Observers\JournalEntryLineObserver::class);
    }
}
