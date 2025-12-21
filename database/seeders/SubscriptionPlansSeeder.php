<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Models\SubscriptionPlan;

class SubscriptionPlansSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            [
                'name' => 'Starter',
                'slug' => 'starter',
                'description' => 'Perfect for small businesses starting their journey',
                'price' => 2500.00,
                'currency' => 'KES',
                'billing_period' => 'monthly',
                'is_active' => true,
                'features' => [
                    // Basic Features
                    'max_users' => 3,
                    'max_products' => 100,
                    'max_customers' => 500,
                    'max_invoices_per_month' => 50,
                    'storage_gb' => 5,
                    
                    // Module Access
                    'modules' => [
                        'pos' => true,
                        'inventory' => true,
                        'sales' => false,
                        'purchasing' => false,
                        'crm' => false,
                        'hr' => false,
                        'payroll' => false,
                        'analytics' => false,
                        'finance' => false,
                    ],
                    
                    // Feature Flags
                    'features' => [
                        'multi_currency' => false,
                        'multi_branch' => false,
                        'advanced_reports' => false,
                        'api_access' => false,
                        'custom_fields' => false,
                        'email_notifications' => true,
                        'sms_notifications' => false,
                        'mpesa_integration' => true,
                        'loyalty_program' => false,
                        'subscriptions' => false,
                        'recurring_invoices' => false,
                        'barcode_scanning' => true,
                        'receipts_printing' => true,
                    ],
                ],
            ],
            [
                'name' => 'Growth',
                'slug' => 'growth',
                'description' => 'For growing businesses that need more features',
                'price' => 7500.00,
                'currency' => 'KES',
                'billing_period' => 'monthly',
                'is_active' => true,
                'features' => [
                    // Enhanced Limits
                    'max_users' => 10,
                    'max_products' => 1000,
                    'max_customers' => 5000,
                    'max_invoices_per_month' => 500,
                    'storage_gb' => 50,
                    
                    // Module Access - More modules enabled
                    'modules' => [
                        'pos' => true,
                        'inventory' => true,
                        'sales' => true,
                        'purchasing' => true,
                        'crm' => true,
                        'hr' => true,
                        'payroll' => false, // Enterprise only
                        'analytics' => true,
                        'finance' => false, // Enterprise only
                    ],
                    
                    // Feature Flags - More features
                    'features' => [
                        'multi_currency' => true,
                        'multi_branch' => true,
                        'advanced_reports' => true,
                        'api_access' => false, // Enterprise only
                        'custom_fields' => true,
                        'email_notifications' => true,
                        'sms_notifications' => true,
                        'mpesa_integration' => true,
                        'loyalty_program' => true,
                        'subscriptions' => true,
                        'recurring_invoices' => true,
                        'barcode_scanning' => true,
                        'receipts_printing' => true,
                    ],
                ],
            ],
            [
                'name' => 'Enterprise',
                'slug' => 'enterprise',
                'description' => 'Complete solution for large businesses',
                'price' => 20000.00,
                'currency' => 'KES',
                'billing_period' => 'monthly',
                'is_active' => true,
                'features' => [
                    // Unlimited/High Limits
                    'max_users' => -1, // -1 means unlimited
                    'max_products' => -1,
                    'max_customers' => -1,
                    'max_invoices_per_month' => -1,
                    'storage_gb' => 500,
                    
                    // Module Access - All modules
                    'modules' => [
                        'pos' => true,
                        'inventory' => true,
                        'sales' => true,
                        'purchasing' => true,
                        'crm' => true,
                        'hr' => true,
                        'payroll' => true,
                        'analytics' => true,
                        'finance' => true,
                    ],
                    
                    // Feature Flags - All features
                    'features' => [
                        'multi_currency' => true,
                        'multi_branch' => true,
                        'advanced_reports' => true,
                        'api_access' => true,
                        'custom_fields' => true,
                        'email_notifications' => true,
                        'sms_notifications' => true,
                        'mpesa_integration' => true,
                        'loyalty_program' => true,
                        'subscriptions' => true,
                        'recurring_invoices' => true,
                        'barcode_scanning' => true,
                        'receipts_printing' => true,
                        'priority_support' => true,
                        'custom_integrations' => true,
                        'white_label' => true,
                    ],
                ],
            ],
        ];

        foreach ($plans as $plan) {
            SubscriptionPlan::updateOrCreate(
                ['slug' => $plan['slug']],
                $plan
            );
        }

        $this->command->info('Subscription plans seeded successfully!');
    }
}
