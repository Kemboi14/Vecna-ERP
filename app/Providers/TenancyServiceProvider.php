<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Core\Exceptions\WorkspaceReadOnlyException;
use Modules\Core\Jobs\MigrateTenantDatabase;
use Modules\Core\Models\Tenant;
use Modules\Core\Services\Settings;
use Modules\Core\Support\Plan;
use Spatie\Permission\PermissionRegistrar;
use Stancl\JobPipeline\JobPipeline;
use Stancl\Tenancy\Events;
use Stancl\Tenancy\Jobs;
use Stancl\Tenancy\Listeners;
use Stancl\Tenancy\Middleware;

class TenancyServiceProvider extends ServiceProvider
{
    public static string $controllerNamespace = '';

    /** Models that may still be written while a workspace is read-only. */
    protected const READ_ONLY_EXEMPT = [
        \Illuminate\Notifications\DatabaseNotification::class,
        \Spatie\Activitylog\Models\Activity::class,
    ];

    public function events(): array
    {
        return [
            Events\TenantCreated::class => [
                JobPipeline::make([
                    Jobs\CreateDatabase::class,
                    MigrateTenantDatabase::class,
                    Jobs\SeedDatabase::class,
                ])->send(fn (Events\TenantCreated $event) => $event->tenant)
                    ->shouldBeQueued(false), // Provisioning is synchronous so sign-up can log the owner straight in.
            ],
            Events\TenantDeleted::class => [
                JobPipeline::make([
                    Jobs\DeleteDatabase::class,
                ])->send(fn (Events\TenantDeleted $event) => $event->tenant)
                    ->shouldBeQueued(false),
            ],
            Events\TenancyInitialized::class => [
                Listeners\BootstrapTenancy::class,
            ],
            Events\TenancyEnded::class => [
                Listeners\RevertToCentralContext::class,
            ],
            Events\SyncedResourceSaved::class => [
                Listeners\UpdateSyncedResource::class,
            ],
        ];
    }

    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->bootEvents();

        // An unknown workspace address is a normal 404, not a server error.
        Middleware\InitializeTenancyByDomain::$onFail = fn () => abort(404, 'This workspace does not exist.');
        $this->bootTenantContextHooks();
        $this->mapRoutes();
        $this->makeTenancyMiddlewareHighestPriority();
    }

    protected function bootEvents(): void
    {
        foreach ($this->events() as $event => $listeners) {
            foreach ($listeners as $listener) {
                if ($listener instanceof JobPipeline) {
                    $listener = $listener->toListener();
                }

                Event::listen($event, $listener);
            }
        }
    }

    protected function bootTenantContextHooks(): void
    {
        Event::listen(Events\TenancyBootstrapped::class, function (Events\TenancyBootstrapped $event) {
            // Each tenant has its own roles/permissions; never share the permission cache.
            app(PermissionRegistrar::class)->cacheKey = 'spatie.permission.cache.tenant.' . $event->tenancy->tenant->getTenantKey();
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $this->forgetModuleInstances();
            app(Settings::class)->flush();
            Plan::flush();
        });

        Event::listen(Events\RevertedToCentralContext::class, function () {
            app(PermissionRegistrar::class)->cacheKey = config('permission.cache.key', 'spatie.permission.cache');
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $this->forgetModuleInstances();
            Plan::flush();
        });

        // Soft lock: block data changes inside a workspace that is not in good standing.
        $guard = function (string $eventName, array $payload) {
            $model = $payload[0] ?? null;
            $tenant = tenant();

            if (! $model instanceof Model || ! $tenant instanceof Tenant || $tenant->isWritable()) {
                return;
            }

            if ($model->getConnectionName() === config('tenancy.database.central_connection')) {
                return;
            }

            foreach (self::READ_ONLY_EXEMPT as $exempt) {
                if ($model instanceof $exempt) {
                    return;
                }
            }

            throw new WorkspaceReadOnlyException($tenant->readOnlyReason());
        };

        Event::listen('eloquent.creating: *', $guard);
        Event::listen('eloquent.updating: *', $guard);
        Event::listen('eloquent.deleting: *', $guard);
    }

    /**
     * Rebuild Vecna's per-tenant services (settings, ledger cache, document services) after
     * switching tenant. Framework scoped services (e.g. Filament's current panel) are kept:
     * forgetting them mid-request would reset the panel to the default one.
     */
    protected function forgetModuleInstances(): void
    {
        $scoped = (fn () => $this->scopedInstances)->call($this->app);

        foreach ($scoped as $abstract) {
            if (is_string($abstract) && str_starts_with($abstract, 'Modules\\')) {
                $this->app->forgetInstance($abstract);
            }
        }
    }

    protected function mapRoutes(): void
    {
        $this->app->booted(function () {
            if (file_exists(base_path('routes/tenant.php'))) {
                Route::namespace(static::$controllerNamespace)->group(base_path('routes/tenant.php'));
            }
        });
    }

    protected function makeTenancyMiddlewareHighestPriority(): void
    {
        $tenancyMiddleware = [
            Middleware\PreventAccessFromCentralDomains::class,
            Middleware\InitializeTenancyByDomain::class,
            Middleware\InitializeTenancyBySubdomain::class,
            Middleware\InitializeTenancyByDomainOrSubdomain::class,
            Middleware\InitializeTenancyByPath::class,
            Middleware\InitializeTenancyByRequestData::class,
        ];

        foreach (array_reverse($tenancyMiddleware) as $middleware) {
            $this->app[\Illuminate\Contracts\Http\Kernel::class]->prependToMiddlewarePriority($middleware);
        }
    }
}
