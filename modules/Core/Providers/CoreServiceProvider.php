<?php

namespace Modules\Core\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Core\Payments\BillingManager;
use Modules\Core\Payments\MpesaPaymentProvider;
use Modules\Core\Payments\StripePaymentProvider;

class CoreServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->singleton(BillingManager::class, function () {
            return new BillingManager([
                app(StripePaymentProvider::class),
                app(MpesaPaymentProvider::class),
            ]);
        });
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
    }
}
