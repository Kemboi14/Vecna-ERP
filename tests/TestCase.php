<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;
use Modules\Core\Models\SubscriptionPlan;
use Modules\Core\Models\Tenant;
use Modules\Core\Services\TenantProvisioner;
use Modules\Core\Support\Plan;

abstract class TestCase extends BaseTestCase
{
    /** @var list<Tenant> */
    protected array $createdTenants = [];

    /**
     * Limit tenant migrations to these modules (plus the tenant core), e.g. ['Inventory', 'Finance', 'CRM'].
     * Null runs every module in config('tenancy.migration_paths').
     *
     * @var list<string>|null
     */
    protected ?array $tenantModules = null;

    protected function setUp(): void
    {
        parent::setUp();

        // One central database file per test process, so parallel runs never clash.
        $central = database_path('testing-central-' . getmypid() . '.sqlite');

        if (! file_exists($central)) {
            touch($central);
            register_shutdown_function(fn () => @unlink($central));
        }

        config(['database.connections.central.database' => $central]);
        \Illuminate\Support\Facades\DB::purge('central');

        Artisan::call('migrate:fresh', ['--database' => 'central', '--force' => true]);
        $this->seed(\Database\Seeders\SubscriptionPlanSeeder::class);
        Plan::flush();
    }

    protected function tearDown(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }

        foreach ($this->createdTenants as $tenant) {
            try {
                $tenant->delete();
            } catch (\Throwable) {
                // Database file may already be gone.
            }
        }

        $this->createdTenants = [];

        parent::tearDown();
    }

    /**
     * Provision a full workspace (database, migrations, seed, owner) and enter it as the owner.
     */
    protected function enterTenant(string $plan = 'enterprise', array $overrides = []): User
    {
        $slug = 't' . substr(md5(uniqid('', true)), 0, 10);

        if ($this->tenantModules !== null) {
            $modules = $this->tenantModules;
            config(['tenancy.migration_paths' => array_values(array_filter(
                config('tenancy.migration_paths'),
                fn (string $path) => ! str_contains($path, '/modules/')
                    || collect($modules)->contains(fn ($m) => str_contains($path, "/modules/{$m}/")),
            ))]);
        }

        $tenant = app(TenantProvisioner::class)->provision($overrides + [
            'name' => 'Test Business Ltd',
            'slug' => $slug,
            'owner_name' => 'Owner Person',
            'owner_email' => "owner@{$slug}.test",
            'owner_password' => 'secret-password',
            'plan_id' => SubscriptionPlan::query()->where('slug', $plan)->value('id'),
            'status' => Tenant::STATUS_ACTIVE,
        ]);

        $tenant->forceFill(['current_period_ends_at' => now()->addMonth()])->save();
        $this->createdTenants[] = $tenant;

        tenancy()->initialize($tenant);

        $owner = User::query()->where('email', "owner@{$slug}.test")->firstOrFail();
        $this->actingAs($owner);

        return $owner;
    }

    protected function tenant(): Tenant
    {
        return tenant();
    }
}
