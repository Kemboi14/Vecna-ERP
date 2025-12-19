<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Models\SubscriptionPlan;

class SubscriptionPlanSeeder extends Seeder
{
    public function run(): void
    {
        SubscriptionPlan::updateOrCreate(
            ['slug' => 'starter'],
            [
                'name' => 'Starter',
                'billing_period' => 'monthly',
                'currency' => 'KES',
                'price' => 2500,
                'features' => [
                    'locations' => 1,
                    'users' => 3,
                    'inventory' => true,
                    'pos' => true,
                    'finance' => false,
                    'api' => false,
                ],
                'is_active' => true
            ]
        );

        SubscriptionPlan::updateOrCreate(
            ['slug' => 'growth'],
            [
                'name' => 'Growth',
                'billing_period' => 'monthly',
                'currency' => 'KES',
                'price' => 7500,
                'features' => [
                    'locations' => 3,
                    'users' => -1,
                    'inventory' => true,
                    'pos' => true,
                    'finance' => true,
                    'api' => true,
                ],
                'is_active' => true
            ]
        );

        SubscriptionPlan::updateOrCreate(
            ['slug' => 'enterprise'],
            [
                'name' => 'Enterprise',
                'billing_period' => 'monthly',
                'currency' => 'KES',
                'price' => 20000,
                'features' => [
                    'locations' => -1,
                    'users' => -1,
                    'inventory' => true,
                    'pos' => true,
                    'finance' => true,
                    'api' => true,
                ],
                'is_active' => true
            ]
        );
    }
}
