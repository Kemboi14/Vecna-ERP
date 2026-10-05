<?php

namespace Tests\Feature;

use App\Models\User;
use Modules\Core\Services\TenantProvisioner;
use Modules\CRM\Models\Customer;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    protected ?array $tenantModules = ['Inventory', 'Finance', 'CRM'];

    public function test_each_workspace_has_its_own_database(): void
    {
        $provision = fn (string $slug) => tap(app(TenantProvisioner::class)->provision([
            'name' => strtoupper($slug), 'slug' => $slug, 'owner_name' => 'Owner',
            'owner_email' => "owner@{$slug}.test", 'owner_password' => 'secret123',
        ]), fn ($t) => $this->createdTenants[] = $t);

        $config = ['tenancy.migration_paths' => array_values(array_filter(config('tenancy.migration_paths'),
            fn ($p) => ! str_contains($p, '/modules/') || preg_match('#/modules/(Inventory|Finance|CRM)/#', $p)))];
        config($config);

        $suffix = substr(md5(uniqid('', true)), 0, 6);
        $a = $provision('alpha' . $suffix);
        $b = $provision('bravo' . $suffix);

        $a->run(fn () => Customer::create(['name' => 'Alpha Customer']));
        $b->run(fn () => Customer::create(['name' => 'Bravo Customer']));

        $a->run(function () use ($suffix) {
            $this->assertSame(['Alpha Customer'], Customer::query()->pluck('name')->all());
            $this->assertSame(["owner@alpha{$suffix}.test"], User::query()->pluck('email')->all());
            $this->assertSame('CUS-00001', Customer::query()->value('code'));
        });

        $b->run(function () {
            $this->assertSame(['Bravo Customer'], Customer::query()->pluck('name')->all());
            $this->assertSame('CUS-00001', Customer::query()->value('code'), 'Numbering is per workspace.');
        });

        // Central database holds no business data.
        $this->assertFalse(\Illuminate\Support\Facades\Schema::connection('central')->hasTable('customers'));
    }
}
