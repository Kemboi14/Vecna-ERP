<?php

declare(strict_types=1);

use Stancl\Tenancy\Database\Models\Domain;

/*
|--------------------------------------------------------------------------
| Vecna tenancy configuration
|--------------------------------------------------------------------------
|
| Vecna uses database-per-tenant isolation (a separate PostgreSQL schema in
| production, a separate SQLite file locally). The central database holds
| only platform data: tenants, domains, plans, billing and super admins.
|
*/

$centralDomains = array_values(array_filter(array_map(
    'trim',
    explode(',', (string) env('TENANCY_CENTRAL_DOMAINS', 'localhost,127.0.0.1'))
)));

$cacheStore = env('CACHE_STORE', 'database');
$taggableStores = ['redis', 'memcached', 'array', 'dynamodb'];

$bootstrappers = [
    Stancl\Tenancy\Bootstrappers\DatabaseTenancyBootstrapper::class,
    Stancl\Tenancy\Bootstrappers\FilesystemTenancyBootstrapper::class,
    Stancl\Tenancy\Bootstrappers\QueueTenancyBootstrapper::class,
];

// Cache tenancy relies on cache tags, which file/database stores do not support.
// With a non-taggable store, tenant cache keys are prefixed in TenancyServiceProvider instead.
if (in_array($cacheStore, $taggableStores, true)) {
    array_splice($bootstrappers, 1, 0, [Stancl\Tenancy\Bootstrappers\CacheTenancyBootstrapper::class]);
}

return [
    'tenant_model' => \Modules\Core\Models\Tenant::class,
    'id_generator' => null, // Tenant ids are readable slugs chosen at sign-up (e.g. "acme").

    'domain_model' => Domain::class,

    /**
     * Domains hosting the central app (landing page, sign-up, super admin panel).
     */
    'central_domains' => $centralDomains,

    /**
     * Tenant domains are created as "{slug}.{suffix}". "localhost" works out of the
     * box in modern browsers because *.localhost resolves to 127.0.0.1.
     */
    'tenant_domain_suffix' => env('TENANT_DOMAIN_SUFFIX', $centralDomains[0] ?? 'localhost'),

    'bootstrappers' => $bootstrappers,

    'database' => [
        'central_connection' => env('CENTRAL_DB_CONNECTION', 'central'),
        'template_tenant_connection' => null,
        'prefix' => env('TENANCY_DB_PREFIX', 'tenant_'),
        'suffix' => env('TENANCY_DB_SUFFIX', ''),
        'managers' => [
            'sqlite' => Stancl\Tenancy\TenantDatabaseManagers\SQLiteDatabaseManager::class,
            'mysql' => Stancl\Tenancy\TenantDatabaseManagers\MySQLDatabaseManager::class,
            'pgsql' => Stancl\Tenancy\TenantDatabaseManagers\PostgreSQLSchemaManager::class,
        ],
    ],

    'cache' => [
        'tag_base' => 'tenant',
    ],

    'filesystem' => [
        'suffix_base' => 'tenant',
        'disks' => [
            'local',
            'public',
        ],
        'root_override' => [
            'local' => '%storage_path%/app/',
            'public' => '%storage_path%/app/public/',
        ],
        'suffix_storage_path' => true,
        /**
         * Disabled: Filament and Livewire load their own CSS/JS through asset(), which must
         * resolve to the shared public directory. Use tenant_asset() for tenant uploads.
         */
        'asset_helper_tenancy' => false,
    ],

    'redis' => [
        'prefix_base' => 'tenant',
        'prefixed_connections' => [],
    ],

    'features' => [],

    /**
     * Registers the tenant asset route (/tenancy/assets/{path}) used by tenant_asset().
     */
    'routes' => true,

    /**
     * Tenant migrations, in dependency order. Each path is migrated in turn by
     * Modules\Core\Jobs\MigrateTenantDatabase, so ordering between modules is
     * guaranteed regardless of migration file names.
     */
    'migration_paths' => [
        database_path('migrations/tenant'),
        base_path('modules/Inventory/Database/Migrations'),
        base_path('modules/Finance/Database/Migrations'),
        base_path('modules/CRM/Database/Migrations'),
        base_path('modules/Purchasing/Database/Migrations'),
        base_path('modules/Sales/Database/Migrations'),
        base_path('modules/POS/Database/Migrations'),
        base_path('modules/HR/Database/Migrations'),
        base_path('modules/Assets/Database/Migrations'),
    ],

    /**
     * Parameters used by the stock tenants:migrate command. Prefer
     * "php artisan vecna:tenants-migrate", which respects module order.
     */
    'migration_parameters' => [
        '--force' => true,
        '--path' => [
            database_path('migrations/tenant'),
            base_path('modules/Inventory/Database/Migrations'),
            base_path('modules/Finance/Database/Migrations'),
            base_path('modules/CRM/Database/Migrations'),
            base_path('modules/Purchasing/Database/Migrations'),
            base_path('modules/Sales/Database/Migrations'),
            base_path('modules/POS/Database/Migrations'),
            base_path('modules/HR/Database/Migrations'),
        base_path('modules/Assets/Database/Migrations'),
            ],
        '--realpath' => true,
    ],

    'seeder_parameters' => [
        '--class' => 'Database\\Seeders\\TenantDatabaseSeeder',
        '--force' => true,
    ],
];
