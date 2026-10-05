<?php

namespace Modules\Core\Console;

use Illuminate\Console\Command;
use Modules\Core\Jobs\MigrateTenantDatabase;
use Modules\Core\Models\Tenant;

class MigrateTenantsCommand extends Command
{
    protected $signature = 'vecna:tenants-migrate {--tenant=* : Only these tenant ids}';

    protected $description = 'Run tenant migrations module by module in dependency order';

    public function handle(): int
    {
        $query = Tenant::query();

        if ($ids = $this->option('tenant')) {
            $query->whereIn('id', $ids);
        }

        $query->each(function (Tenant $tenant) {
            $this->components->task("Migrating {$tenant->id}", fn () => MigrateTenantDatabase::migrate($tenant->id));
        });

        return self::SUCCESS;
    }
}
