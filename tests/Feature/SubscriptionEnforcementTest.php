<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Modules\Core\Exceptions\WorkspaceReadOnlyException;
use Modules\Core\Models\Tenant;
use Modules\CRM\Models\Customer;
use Tests\TestCase;

class SubscriptionEnforcementTest extends TestCase
{
    protected ?array $tenantModules = ['Inventory', 'Finance', 'CRM'];

    public function test_expired_trial_makes_the_workspace_read_only_but_readable(): void
    {
        $this->enterTenant();
        Customer::create(['name' => 'Existing Customer']);

        tenant()->forceFill(['subscription_status' => Tenant::STATUS_TRIALING, 'trial_ends_at' => now()->subDay()])->save();

        $this->assertSame(1, Customer::query()->count());

        $this->expectException(WorkspaceReadOnlyException::class);
        Customer::create(['name' => 'Blocked Customer']);
    }

    public function test_active_workspace_can_write(): void
    {
        $this->enterTenant();

        $this->assertNotNull(Customer::create(['name' => 'Allowed'])->code);
    }

    public function test_daily_lifecycle_marks_past_due_then_suspends(): void
    {
        $this->enterTenant();
        $tenant = tenant();
        tenancy()->end();

        $tenant->forceFill(['subscription_status' => Tenant::STATUS_ACTIVE, 'current_period_ends_at' => now()->subDay()])->save();

        Artisan::call('vecna:subscriptions');
        $tenant->refresh();
        $this->assertSame(Tenant::STATUS_PAST_DUE, $tenant->subscription_status);
        $this->assertTrue($tenant->isWritable(), 'Grace period keeps the workspace writable.');

        $tenant->forceFill(['grace_ends_at' => now()->subMinute()])->save();
        Artisan::call('vecna:subscriptions');
        $this->assertSame(Tenant::STATUS_SUSPENDED, $tenant->refresh()->subscription_status);
        $this->assertFalse($tenant->isWritable());
    }
}
