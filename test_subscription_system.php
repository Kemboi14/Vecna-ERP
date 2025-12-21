<?php

/**
 * Subscription System Test Script
 * 
 * This script tests the complete subscription system with three businesses:
 * - Business X (Mama Pima Shop): Starter Plan
 * - Business Y (Nairobi Tech Solutions): Growth Plan  
 * - Business Z (Kenya Enterprise Group): Enterprise Plan
 * 
 * Tests include:
 * 1. Module access restrictions
 * 2. Feature access controls
 * 3. Payment suspension and grace periods
 * 4. Automatic service blocking
 */

require __DIR__ . '/vendor/autoload.php';

use Illuminate\Support\Facades\Artisan;
use Modules\Core\Models\Tenant;
use Modules\Core\Models\SubscriptionPlan;
use Modules\Core\Services\SubscriptionService;
use App\Models\User;

$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

echo "╔══════════════════════════════════════════════════════════════╗\n";
echo "║       SUBSCRIPTION SYSTEM COMPREHENSIVE TEST                 ║\n";
echo "╚══════════════════════════════════════════════════════════════╝\n\n";

$subscriptionService = app(SubscriptionService::class);
$testsPassed = 0;
$testsFailed = 0;
$testsTotal = 0;

function testResult($name, $passed, &$testsPassed, &$testsFailed, &$testsTotal) {
    $testsTotal++;
    if ($passed) {
        $testsPassed++;
        echo "✅ PASS: $name\n";
    } else {
        $testsFailed++;
        echo "❌ FAIL: $name\n";
    }
}

// Step 1: Seed Subscription Plans
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "Step 1: Creating Subscription Plans\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";

Artisan::call('db:seed', ['--class' => 'SubscriptionPlansSeeder']);

$starterPlan = SubscriptionPlan::where('slug', 'starter')->first();
$growthPlan = SubscriptionPlan::where('slug', 'growth')->first();
$enterprisePlan = SubscriptionPlan::where('slug', 'enterprise')->first();

echo "Created plans:\n";
echo "  - Starter: KES " . number_format($starterPlan->price, 2) . "/month\n";
echo "  - Growth: KES " . number_format($growthPlan->price, 2) . "/month\n";
echo "  - Enterprise: KES " . number_format($enterprisePlan->price, 2) . "/month\n\n";

// Step 2: Create Test Businesses
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "Step 2: Creating Test Businesses\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";

// Business X - Starter Plan (Small shop)
$businessX = Tenant::create([
    'id' => 'mama-pima-shop',
    'name' => 'Mama Pima General Shop',
    'plan_id' => $starterPlan->id,
    'is_active' => true,
    'subscription_status' => 'active',
    'current_period_ends_at' => now()->addMonth(),
    'data' => [
        'owner' => 'Grace Pima',
        'phone' => '+254722123456',
        'email' => 'grace@mamapima.co.ke',
        'location' => 'Kibera, Nairobi',
    ],
]);
$businessX->domains()->create(['domain' => 'mama-pima.' . config('app.domain', 'localhost')]);
echo "✓ Created Business X: Mama Pima General Shop (Starter Plan)\n";

// Business Y - Growth Plan (Medium tech company)
$businessY = Tenant::create([
    'id' => 'nairobi-tech-solutions',
    'name' => 'Nairobi Tech Solutions Ltd',
    'plan_id' => $growthPlan->id,
    'is_active' => true,
    'subscription_status' => 'active',
    'current_period_ends_at' => now()->addMonth(),
    'data' => [
        'owner' => 'John Kamau',
        'phone' => '+254733987654',
        'email' => 'john@naitech.co.ke',
        'location' => 'Westlands, Nairobi',
    ],
]);
$businessY->domains()->create(['domain' => 'naitech.' . config('app.domain', 'localhost')]);
echo "✓ Created Business Y: Nairobi Tech Solutions (Growth Plan)\n";

// Business Z - Enterprise Plan (Large enterprise)
$businessZ = Tenant::create([
    'id' => 'kenya-enterprise-group',
    'name' => 'Kenya Enterprise Group',
    'plan_id' => $enterprisePlan->id,
    'is_active' => true,
    'subscription_status' => 'active',
    'current_period_ends_at' => now()->addMonth(),
    'data' => [
        'owner' => 'Mary Wanjiru',
        'phone' => '+254711456789',
        'email' => 'mary@keg.co.ke',
        'location' => 'Upper Hill, Nairobi',
    ],
]);
$businessZ->domains()->create(['domain' => 'keg.' . config('app.domain', 'localhost')]);
echo "✓ Created Business Z: Kenya Enterprise Group (Enterprise Plan)\n\n";

// Step 3: Test Module Access Restrictions
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "Step 3: Testing Module Access Restrictions\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";

echo "\nBusiness X (Starter Plan) - Module Access:\n";
testResult("Can access POS", 
    $subscriptionService->hasModuleAccess($businessX, 'pos') === true, 
    $testsPassed, $testsFailed, $testsTotal);
testResult("Can access Inventory", 
    $subscriptionService->hasModuleAccess($businessX, 'inventory') === true, 
    $testsPassed, $testsFailed, $testsTotal);
testResult("CANNOT access HR", 
    $subscriptionService->hasModuleAccess($businessX, 'hr') === false, 
    $testsPassed, $testsFailed, $testsTotal);
testResult("CANNOT access Payroll", 
    $subscriptionService->hasModuleAccess($businessX, 'payroll') === false, 
    $testsPassed, $testsFailed, $testsTotal);
testResult("CANNOT access Finance", 
    $subscriptionService->hasModuleAccess($businessX, 'finance') === false, 
    $testsPassed, $testsFailed, $testsTotal);

echo "\nBusiness Y (Growth Plan) - Module Access:\n";
testResult("Can access POS", 
    $subscriptionService->hasModuleAccess($businessY, 'pos') === true, 
    $testsPassed, $testsFailed, $testsTotal);
testResult("Can access HR", 
    $subscriptionService->hasModuleAccess($businessY, 'hr') === true, 
    $testsPassed, $testsFailed, $testsTotal);
testResult("Can access CRM", 
    $subscriptionService->hasModuleAccess($businessY, 'crm') === true, 
    $testsPassed, $testsFailed, $testsTotal);
testResult("CANNOT access Payroll", 
    $subscriptionService->hasModuleAccess($businessY, 'payroll') === false, 
    $testsPassed, $testsFailed, $testsTotal);
testResult("CANNOT access Finance", 
    $subscriptionService->hasModuleAccess($businessY, 'finance') === false, 
    $testsPassed, $testsFailed, $testsTotal);

echo "\nBusiness Z (Enterprise Plan) - Module Access:\n";
testResult("Can access ALL modules - Payroll", 
    $subscriptionService->hasModuleAccess($businessZ, 'payroll') === true, 
    $testsPassed, $testsFailed, $testsTotal);
testResult("Can access ALL modules - Finance", 
    $subscriptionService->hasModuleAccess($businessZ, 'finance') === true, 
    $testsPassed, $testsFailed, $testsTotal);
testResult("Can access ALL modules - Analytics", 
    $subscriptionService->hasModuleAccess($businessZ, 'analytics') === true, 
    $testsPassed, $testsFailed, $testsTotal);

// Step 4: Test Feature Access
echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "Step 4: Testing Feature Access Controls\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";

echo "\nBusiness X (Starter Plan) - Feature Access:\n";
testResult("Has M-Pesa integration", 
    $subscriptionService->hasFeatureAccess($businessX, 'mpesa_integration') === true, 
    $testsPassed, $testsFailed, $testsTotal);
testResult("CANNOT use Multi-Currency", 
    $subscriptionService->hasFeatureAccess($businessX, 'multi_currency') === false, 
    $testsPassed, $testsFailed, $testsTotal);
testResult("CANNOT use API Access", 
    $subscriptionService->hasFeatureAccess($businessX, 'api_access') === false, 
    $testsPassed, $testsFailed, $testsTotal);

echo "\nBusiness Y (Growth Plan) - Feature Access:\n";
testResult("Has Multi-Currency", 
    $subscriptionService->hasFeatureAccess($businessY, 'multi_currency') === true, 
    $testsPassed, $testsFailed, $testsTotal);
testResult("Has Loyalty Program", 
    $subscriptionService->hasFeatureAccess($businessY, 'loyalty_program') === true, 
    $testsPassed, $testsFailed, $testsTotal);
testResult("CANNOT use API Access (Enterprise only)", 
    $subscriptionService->hasFeatureAccess($businessY, 'api_access') === false, 
    $testsPassed, $testsFailed, $testsTotal);

echo "\nBusiness Z (Enterprise Plan) - Feature Access:\n";
testResult("Has API Access", 
    $subscriptionService->hasFeatureAccess($businessZ, 'api_access') === true, 
    $testsPassed, $testsFailed, $testsTotal);
testResult("Has Advanced Reports", 
    $subscriptionService->hasFeatureAccess($businessZ, 'advanced_reports') === true, 
    $testsPassed, $testsFailed, $testsTotal);
testResult("Has White Label", 
    $subscriptionService->hasFeatureAccess($businessZ, 'white_label') === true, 
    $testsPassed, $testsFailed, $testsTotal);

// Step 5: Test Resource Limits
echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "Step 5: Testing Resource Limits\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";

echo "\nBusiness X (Starter Plan) - Limits:\n";
$maxUsers = $subscriptionService->getLimit($businessX, 'max_users');
echo "  Max Users: $maxUsers\n";
testResult("Can add 2 users (under limit of 3)", 
    $subscriptionService->isWithinLimit($businessX, 'max_users', 2) === true, 
    $testsPassed, $testsFailed, $testsTotal);
testResult("CANNOT add 3 users (at limit)", 
    $subscriptionService->isWithinLimit($businessX, 'max_users', 3) === false, 
    $testsPassed, $testsFailed, $testsTotal);

$maxProducts = $subscriptionService->getLimit($businessX, 'max_products');
echo "  Max Products: $maxProducts\n";
testResult("Can add 50 products (under limit of 100)", 
    $subscriptionService->isWithinLimit($businessX, 'max_products', 50) === true, 
    $testsPassed, $testsFailed, $testsTotal);

echo "\nBusiness Z (Enterprise Plan) - Unlimited:\n";
testResult("Can add 1000 users (unlimited)", 
    $subscriptionService->isWithinLimit($businessZ, 'max_users', 1000) === true, 
    $testsPassed, $testsFailed, $testsTotal);
testResult("Can add 50000 products (unlimited)", 
    $subscriptionService->isWithinLimit($businessZ, 'max_products', 50000) === true, 
    $testsPassed, $testsFailed, $testsTotal);

// Step 6: Test Payment Status and Suspension
echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "Step 6: Testing Payment Status and Automatic Suspension\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";

// Simulate Business Y missing payment
echo "\n📅 Simulating Business Y (Nairobi Tech) missing payment...\n";
$businessY->update([
    'current_period_ends_at' => now()->subDay(), // Period ended yesterday
]);
$businessY->refresh();

testResult("Business Y marked as past_due after period expires", 
    $subscriptionService->isSubscriptionActive($businessY) === false, 
    $testsPassed, $testsFailed, $testsTotal);

$businessY->refresh();
testResult("Business Y status changed to past_due", 
    $businessY->subscription_status === 'past_due', 
    $testsPassed, $testsFailed, $testsTotal);

echo "  Grace period ends: " . $businessY->grace_ends_at->format('Y-m-d H:i') . "\n";
testResult("Grace period set (7 days)", 
    $businessY->grace_ends_at !== null, 
    $testsPassed, $testsFailed, $testsTotal);

// Test access during grace period
echo "\n⏳ Testing access during grace period...\n";
testResult("Can still access during grace period", 
    $subscriptionService->isSubscriptionActive($businessY) === true, 
    $testsPassed, $testsFailed, $testsTotal);

// Simulate grace period expiry
echo "\n⚠️  Simulating grace period expiry...\n";
$businessY->update([
    'grace_ends_at' => now()->subHour(), // Grace period ended
]);
$businessY->refresh();

testResult("Service suspended after grace period", 
    $subscriptionService->isSubscriptionActive($businessY) === false, 
    $testsPassed, $testsFailed, $testsTotal);

$businessY->refresh();
testResult("Business Y status changed to suspended", 
    $businessY->subscription_status === 'suspended', 
    $testsPassed, $testsFailed, $testsTotal);

echo "\n💰 Processing payment to reactivate Business Y...\n";
$paymentSuccess = $subscriptionService->processPayment($businessY, $growthPlan->price);
testResult("Payment processed successfully", 
    $paymentSuccess === true, 
    $testsPassed, $testsFailed, $testsTotal);

$businessY->refresh();
testResult("Business Y reactivated after payment", 
    $businessY->subscription_status === 'active', 
    $testsPassed, $testsFailed, $testsTotal);
testResult("New period set after payment", 
    $businessY->current_period_ends_at !== null && $businessY->current_period_ends_at->isFuture(), 
    $testsPassed, $testsFailed, $testsTotal);

// Step 7: Test Trial Period
echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "Step 7: Testing Trial Period\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";

// Create trial business
$trialBusiness = Tenant::create([
    'id' => 'trial-business',
    'name' => 'Trial Business',
    'plan_id' => $starterPlan->id,
    'is_active' => true,
]);
echo "\n🆓 Starting 14-day trial for new business...\n";
$subscriptionService->startTrial($trialBusiness, 14);
$trialBusiness->refresh();

testResult("Trial business is active", 
    $subscriptionService->isSubscriptionActive($trialBusiness) === true, 
    $testsPassed, $testsFailed, $testsTotal);
testResult("Trial status set correctly", 
    $trialBusiness->subscription_status === 'trialing', 
    $testsPassed, $testsFailed, $testsTotal);

// Simulate trial expiry
echo "\n⏰ Simulating trial expiry...\n";
$trialBusiness->update(['trial_ends_at' => now()->subDay()]);
$trialBusiness->refresh();

testResult("Service suspended after trial expires", 
    $subscriptionService->isSubscriptionActive($trialBusiness) === false, 
    $testsPassed, $testsFailed, $testsTotal);

// Step 8: Test Plan Upgrades
echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "Step 8: Testing Plan Upgrades\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";

echo "\n⬆️  Upgrading Business X from Starter to Growth plan...\n";
$upgradeSuccess = $subscriptionService->changePlan($businessX, $growthPlan);
testResult("Plan upgrade successful", 
    $upgradeSuccess === true, 
    $testsPassed, $testsFailed, $testsTotal);

$businessX->refresh();
testResult("Business X now has Growth plan", 
    $businessX->plan_id === $growthPlan->id, 
    $testsPassed, $testsFailed, $testsTotal);
testResult("Business X can now access HR module", 
    $subscriptionService->hasModuleAccess($businessX, 'hr') === true, 
    $testsPassed, $testsFailed, $testsTotal);
testResult("Business X now has multi-currency feature", 
    $subscriptionService->hasFeatureAccess($businessX, 'multi_currency') === true, 
    $testsPassed, $testsFailed, $testsTotal);

// Final Summary
echo "\n╔══════════════════════════════════════════════════════════════╗\n";
echo "║                    TEST SUMMARY                              ║\n";
echo "╚══════════════════════════════════════════════════════════════╝\n\n";

echo "Total Tests: $testsTotal\n";
echo "✅ Passed: $testsPassed\n";
echo "❌ Failed: $testsFailed\n";
echo "Success Rate: " . round(($testsPassed / $testsTotal) * 100, 2) . "%\n\n";

echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "Subscription Summary:\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

foreach ([$businessX, $businessY, $businessZ] as $business) {
    $business->refresh();
    $status = $subscriptionService->getSubscriptionStatus($business);
    
    echo "📊 {$business->name}\n";
    echo "   Plan: {$status['plan_name']}\n";
    echo "   Status: {$status['status']}\n";
    echo "   Active: " . ($status['is_active'] ? 'Yes' : 'No') . "\n";
    if ($status['current_period_ends_at']) {
        echo "   Period Ends: {$status['current_period_ends_at']->format('Y-m-d H:i')}\n";
    }
    echo "\n";
}

if ($testsFailed === 0) {
    echo "🎉 ALL TESTS PASSED! Subscription system is working perfectly!\n\n";
    exit(0);
} else {
    echo "⚠️  Some tests failed. Please review the results above.\n\n";
    exit(1);
}
