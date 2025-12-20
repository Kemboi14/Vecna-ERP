<?php

namespace Tests\Feature;

use Modules\Core\Models\Tenant;
use Modules\Core\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Illuminate\Support\Facades\Route;

class SubscriptionEnforcementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->markTestSkipped('Requires full tenancy and subscription infrastructure');
    }

    /** @test */
    public function it_blocks_writes_when_subscription_is_not_active()
    {
        $this->markTestSkipped('Skipping subscription enforcement test - requires full tenancy setup');
        
        $tenant = Tenant::create(['id' => 'test-tenant', 'name' => 'Test', 'subscription_status' => 'suspended']);

        tenancy()->initialize($tenant);
        $user = User::create(['name' => 'Owner', 'email' => 'owner@test.com', 'password' => bcrypt('password')]);
        tenancy()->end();

        // Simulate a tenant-routed request to a write endpoint
        Route::get('/test-write', function () {
            return response()->json(['ok' => true]);
        })->middleware(['web', 'tenancy', 'auth']);

        // Authenticate as tenant user
        $this->actingAs($user);
        tenancy()->initialize($tenant);

        // Expect 403 due to subscription enforcement
        $response = $this->get('/test-write');
        $response->assertStatus(403);
    }

    /** @test */
    public function it_allows_writes_when_subscription_is_active()
    {
        $this->markTestSkipped('Skipping subscription enforcement test - requires full tenancy setup');
        
        $tenant = Tenant::create(['id' => 'test-tenant', 'name' => 'Test', 'subscription_status' => 'active']);

        tenancy()->initialize($tenant);
        $user = User::create(['name' => 'Owner', 'email' => 'owner@test.com', 'password' => bcrypt('password')]);
        tenancy()->end();

        Route::get('/test-write', function () {
            return response()->json(['ok' => true]);
        })->middleware(['web', 'tenancy', 'auth']);

        $this->actingAs($user);
        tenancy()->initialize($tenant);

        $response = $this->get('/test-write');
        $response->assertOk();
    }
}
