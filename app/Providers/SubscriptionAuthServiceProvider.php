<?php

namespace App\Providers;

use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;
use Modules\Core\Services\SubscriptionService;

class SubscriptionAuthServiceProvider extends ServiceProvider
{
    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        $subscriptionService = app(SubscriptionService::class);

        // Module access gates
        Gate::define('access-module', function ($user, string $module) use ($subscriptionService) {
            $tenant = tenancy()->tenant;
            return $tenant && $subscriptionService->hasModuleAccess($tenant, $module);
        });

        // Feature access gates
        Gate::define('use-feature', function ($user, string $feature) use ($subscriptionService) {
            $tenant = tenancy()->tenant;
            return $tenant && $subscriptionService->hasFeatureAccess($tenant, $feature);
        });

        // Resource limit gates
        Gate::define('within-limit', function ($user, string $resource, int $currentCount) use ($subscriptionService) {
            $tenant = tenancy()->tenant;
            return $tenant && $subscriptionService->isWithinLimit($tenant, $resource, $currentCount);
        });

        // Specific module gates
        Gate::define('access-pos', fn($user) => Gate::allows('access-module', 'pos'));
        Gate::define('access-inventory', fn($user) => Gate::allows('access-module', 'inventory'));
        Gate::define('access-sales', fn($user) => Gate::allows('access-module', 'sales'));
        Gate::define('access-purchasing', fn($user) => Gate::allows('access-module', 'purchasing'));
        Gate::define('access-crm', fn($user) => Gate::allows('access-module', 'crm'));
        Gate::define('access-hr', fn($user) => Gate::allows('access-module', 'hr'));
        Gate::define('access-payroll', fn($user) => Gate::allows('access-module', 'payroll'));
        Gate::define('access-analytics', fn($user) => Gate::allows('access-module', 'analytics'));
        Gate::define('access-finance', fn($user) => Gate::allows('access-module', 'finance'));

        // Specific feature gates
        Gate::define('use-multi-currency', fn($user) => Gate::allows('use-feature', 'multi_currency'));
        Gate::define('use-multi-branch', fn($user) => Gate::allows('use-feature', 'multi_branch'));
        Gate::define('use-api-access', fn($user) => Gate::allows('use-feature', 'api_access'));
        Gate::define('use-advanced-reports', fn($user) => Gate::allows('use-feature', 'advanced_reports'));
        Gate::define('use-loyalty-program', fn($user) => Gate::allows('use-feature', 'loyalty_program'));
    }
}
