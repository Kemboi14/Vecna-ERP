<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Models\SubscriptionPlan;

/**
 * Default Vecna plans (KES, VAT inclusive). Prices and limits can be edited in /admin.
 */
class SubscriptionPlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            [
                'slug' => 'starter',
                'name' => 'Starter',
                'description' => 'For a single shop selling over the counter.',
                'price' => 2500,
                'yearly_price' => 25000,
                'features' => [
                    'modules' => ['inventory', 'pos', 'crm', 'reports'],
                    'limits' => ['max_users' => 3, 'max_locations' => 1, 'max_employees' => 0],
                ],
                'highlights' => ['Point of sale with M-Pesa', 'Stock control', 'Customer records', 'Daily sales reports'],
                'sort_order' => 1,
            ],
            [
                'slug' => 'business',
                'name' => 'Business',
                'description' => 'Invoicing, purchasing and full accounting for growing SMEs.',
                'price' => 7500,
                'yearly_price' => 75000,
                'is_featured' => true,
                'features' => [
                    'modules' => ['inventory', 'pos', 'sales', 'purchasing', 'finance', 'crm', 'reports'],
                    'limits' => ['max_users' => 10, 'max_locations' => 3, 'max_employees' => 0],
                ],
                'highlights' => ['Everything in Starter', 'KRA-ready invoices and VAT returns', 'Purchasing and supplier bills', 'Profit & loss and balance sheet'],
                'sort_order' => 2,
            ],
            [
                'slug' => 'enterprise',
                'name' => 'Enterprise',
                'description' => 'Multi-branch operations with HR and payroll.',
                'price' => 18000,
                'yearly_price' => 180000,
                'features' => [
                    'modules' => ['inventory', 'pos', 'sales', 'purchasing', 'finance', 'crm', 'hr', 'reports'],
                    'limits' => ['max_users' => -1, 'max_locations' => -1, 'max_employees' => -1],
                ],
                'highlights' => ['Everything in Business', 'Payroll with PAYE, SHIF, NSSF and Housing Levy', 'Unlimited branches and users', 'Priority support'],
                'sort_order' => 3,
            ],
        ];

        foreach ($plans as $plan) {
            SubscriptionPlan::updateOrCreate(['slug' => $plan['slug']], $plan + [
                'currency' => 'KES',
                'billing_period' => 'monthly',
                'is_active' => true,
                'is_featured' => false,
            ]);
        }
    }
}
