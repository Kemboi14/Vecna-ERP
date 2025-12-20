<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use Modules\Core\Models\Tenant;
use Modules\Core\Models\SubscriptionPlan;
use Illuminate\Support\Facades\Hash;

class TestUserSeeder extends Seeder
{
    public function run(): void
    {
        // Get or create test user
        $user = User::firstOrCreate(
            ['email' => 'test@vecna.com'],
            [
                'name' => 'Test User',
                'password' => Hash::make('password')
            ]
        );

        // Get first available plan
        $plan = SubscriptionPlan::first();

        // Create a test tenant
        $tenant = Tenant::firstOrCreate(
            ['id' => 'testcompany'],
            [
                'name' => 'Test Company',
                'plan_id' => $plan->id,
                'is_active' => true,
                'subscription_status' => 'active',
                'data' => [
                    'industry' => 'Technology',
                    'phone' => '+254 700 000000',
                ]
            ]
        );

        // Create domain for tenant
        if (!$tenant->domains()->where('domain', 'testcompany.vecna.test')->exists()) {
            $tenant->domains()->create(['domain' => 'testcompany.vecna.test']);
        }

        // Attach user to tenant with admin role
        if (!$user->tenants()->where('tenant_id', $tenant->id)->exists()) {
            $user->tenants()->attach($tenant->id, ['role' => 'admin']);
        }

        $this->command->info('Test user setup complete!');
        $this->command->info('Email: test@vecna.com');
        $this->command->info('Password: password');
        $this->command->info('Tenant: ' . $tenant->name);
    }
}
