<?php

namespace Modules\Core\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Core\Console\MigrateTenantsCommand;
use Modules\Core\Payments\BillingManager;
use Modules\Core\Payments\MpesaPaymentProvider;
use Modules\Core\Payments\StripePaymentProvider;
use Modules\Core\Services\Settings;
use Modules\Core\Services\SubscriptionService;
use Modules\Core\Services\TenantProvisioner;
use Modules\Core\Services\UsageTrackingService;

class CoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Settings are tenant data: one instance per request/job, flushed when tenancy switches.
        $this->app->scoped(Settings::class);
        $this->app->singleton(SubscriptionService::class);
        $this->app->singleton(TenantProvisioner::class);
        $this->app->bind(UsageTrackingService::class);

        $this->app->singleton(BillingManager::class, fn ($app) => new BillingManager([
            $app->make(StripePaymentProvider::class),
            $app->make(MpesaPaymentProvider::class),
        ]));
    }

    public function boot(): void
    {
        // Central tables only (subscription plans). Tenant migrations are listed in config/tenancy.php.
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'core');

        if ($this->app->runningInConsole()) {
            $this->commands([MigrateTenantsCommand::class]);
        }
    }
}
