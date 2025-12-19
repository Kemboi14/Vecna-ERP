<?php

namespace Modules\Analytics\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Analytics\Services\AnalyticsService;
use Modules\Analytics\Services\ETLService;
use Modules\Analytics\Services\DashboardService;
use Modules\Analytics\Services\ReportService;
use Modules\Analytics\Services\AlertService;

class AnalyticsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AnalyticsService::class);
        $this->app->singleton(ETLService::class);
        $this->app->singleton(DashboardService::class);
        $this->app->singleton(ReportService::class);
        $this->app->singleton(AlertService::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        
        // Load routes, views, etc. if needed
        // $this->loadRoutesFrom(__DIR__ . '/../Routes/web.php');
        // $this->loadViewsFrom(__DIR__ . '/../Resources/views', 'analytics');
    }
}
