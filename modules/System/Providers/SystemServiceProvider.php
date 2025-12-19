<?php

namespace Modules\System\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\System\Services\PerformanceService;
use Modules\System\Services\QueueService;
use Modules\System\Services\BackupService;
use Modules\System\Services\RateLimitService;
use Modules\System\Services\MonitoringService;

class SystemServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PerformanceService::class, function ($app) {
            return new PerformanceService();
        });

        $this->app->singleton(QueueService::class, function ($app) {
            return new QueueService();
        });

        $this->app->singleton(BackupService::class, function ($app) {
            return new BackupService();
        });

        $this->app->singleton(RateLimitService::class, function ($app) {
            return new RateLimitService();
        });

        $this->app->singleton(MonitoringService::class, function ($app) {
            return new MonitoringService();
        });
    }

    public function boot(): void
    {
        // Register middleware for rate limiting
        $this->app['router']->aliasMiddleware('api.rate_limit', \Modules\System\Middleware\ApiRateLimit::class);
        $this->app['router']->aliasMiddleware('auth.rate_limit', \Modules\System\Middleware\AuthRateLimit::class);
        
        // Register error handler for monitoring
        $this->app->singleton(
            \Illuminate\Contracts\Debug\ExceptionHandler::class,
            \Modules\System\Handlers\MonitoringExceptionHandler::class
        );
    }
}
