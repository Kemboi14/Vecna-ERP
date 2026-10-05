<?php

namespace Modules\Core\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;
use Stancl\Tenancy\Contracts\TenantWithDatabase;

/**
 * Migrates a tenant database one module path at a time, in the order defined by
 * config('tenancy.migration_paths'), so cross-module foreign keys always resolve.
 */
class MigrateTenantDatabase implements ShouldQueue
{
    use InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(protected TenantWithDatabase $tenant)
    {
    }

    public function handle(): void
    {
        static::migrate((string) $this->tenant->getTenantKey());
    }

    public static function migrate(string $tenantId): void
    {
        foreach (config('tenancy.migration_paths', []) as $path) {
            if (! is_dir($path)) {
                continue;
            }

            $exitCode = Artisan::call('tenants:migrate', [
                '--tenants' => [$tenantId],
                '--path' => [$path],
                '--realpath' => true,
                '--force' => true,
            ]);

            if ($exitCode !== 0) {
                throw new \RuntimeException("Tenant migration failed for [{$tenantId}] at [{$path}]: " . Artisan::output());
            }
        }
    }
}
