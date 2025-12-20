<?php

namespace Tests\Feature;

use Modules\Core\Models\Tenant;
use Modules\Core\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->markTestSkipped('Requires full tenancy and subscription infrastructure');
    }

    /** @test */
    public function it_isolates_tenant_data_by_schema()
    {
        $this->markTestSkipped('Skipping tenant isolation test - requires full tenancy setup');
        
        // Create two tenants
        $tenantA = Tenant::create(['id' => 'tenant-a', 'name' => 'Tenant A']);
        $tenantB = Tenant::create(['id' => 'tenant-b', 'name' => 'Tenant B']);

        tenancy()->initialize($tenantA);
        $userA = User::create(['name' => 'User A', 'email' => 'user-a@test.com', 'password' => bcrypt('password')]);
        tenancy()->end();

        tenancy()->initialize($tenantB);
        $userB = User::create(['name' => 'User B', 'email' => 'user-b@test.com', 'password' => bcrypt('password')]);
        tenancy()->end();

        // Verify data is isolated
        tenancy()->initialize($tenantA);
        $this->assertDatabaseHas('users', ['email' => 'user-a@test.com']);
        $this->assertDatabaseMissing('users', ['email' => 'user-b@test.com']);
        tenancy()->end();

        tenancy()->initialize($tenantB);
        $this->assertDatabaseHas('users', ['email' => 'user-b@test.com']);
        $this->assertDatabaseMissing('users', ['email' => 'user-a@test.com']);
        tenancy()->end();
    }
}
