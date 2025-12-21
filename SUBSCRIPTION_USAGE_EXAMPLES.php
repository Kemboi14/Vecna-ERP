<?php

/**
 * Example: How to Protect Routes with Subscription Middleware
 * 
 * This file shows practical examples of protecting routes and resources
 * based on subscription plans, modules, and features.
 */

use Illuminate\Support\Facades\Route;

// ============================================================================
// EXAMPLE 1: Protect entire module with subscription check
// ============================================================================

Route::middleware(['check.subscription'])->group(function () {
    // These routes require active subscription
    Route::get('/dashboard', [DashboardController::class, 'index']);
    Route::get('/reports', [ReportController::class, 'index']);
});

// ============================================================================
// EXAMPLE 2: Protect specific module (HR only available in Growth+)
// ============================================================================

Route::middleware(['check.subscription', 'check.module:hr'])->prefix('hr')->group(function () {
    Route::resource('employees', EmployeeController::class);
    Route::resource('departments', DepartmentController::class);
    Route::get('attendance', [AttendanceController::class, 'index']);
});

// ============================================================================
// EXAMPLE 3: Protect Payroll (Enterprise only)
// ============================================================================

Route::middleware(['check.subscription', 'check.module:payroll'])->prefix('payroll')->group(function () {
    Route::get('/', [PayrollController::class, 'index']);
    Route::post('/process', [PayrollController::class, 'process']);
    Route::get('/records', [PayrollController::class, 'records']);
});

// ============================================================================
// EXAMPLE 4: Protect specific features
// ============================================================================

// API Access (Enterprise only)
Route::middleware(['check.subscription', 'check.feature:api_access'])->prefix('api')->group(function () {
    Route::apiResource('products', ProductApiController::class);
    Route::apiResource('customers', CustomerApiController::class);
});

// Advanced Reports (Growth+)
Route::middleware(['check.subscription', 'check.feature:advanced_reports'])->group(function () {
    Route::get('/reports/advanced/sales', [AdvancedReportController::class, 'sales']);
    Route::get('/reports/advanced/profit-loss', [AdvancedReportController::class, 'profitLoss']);
});

// Multi-Branch (Growth+)
Route::middleware(['check.subscription', 'check.feature:multi_branch'])->group(function () {
    Route::resource('branches', BranchController::class);
    Route::get('/reports/by-branch', [ReportController::class, 'byBranch']);
});

// ============================================================================
// EXAMPLE 5: Combining multiple checks
// ============================================================================

Route::middleware(['check.subscription', 'check.module:crm', 'check.feature:loyalty_program'])->group(function () {
    // CRM module + Loyalty feature (Growth+)
    Route::get('/loyalty/points', [LoyaltyController::class, 'points']);
    Route::post('/loyalty/redeem', [LoyaltyController::class, 'redeem']);
});

// ============================================================================
// EXAMPLE 6: Controller-based protection
// ============================================================================

class PayrollController extends Controller
{
    public function __construct()
    {
        // Protect all methods in this controller
        $this->middleware(['check.subscription', 'check.module:payroll']);
    }
    
    public function index()
    {
        // Only accessible to Enterprise plan
        return view('payroll.index');
    }
}

// ============================================================================
// EXAMPLE 7: Using Gates in Blade Views
// ============================================================================

// In a Blade template:
/*
@can('access-payroll')
    <a href="/payroll">Payroll Management</a>
@else
    <div class="upgrade-prompt">
        Payroll is only available in Enterprise plan.
        <a href="/upgrade">Upgrade Now</a>
    </div>
@endcan

@can('use-multi-currency')
    <select name="currency">
        <option value="KES">KES</option>
        <option value="USD">USD</option>
        <option value="EUR">EUR</option>
    </select>
@endcan

@can('use-api-access')
    <button onclick="generateApiKey()">Generate API Key</button>
@endcan
*/

// ============================================================================
// EXAMPLE 8: Checking limits before creating resources
// ============================================================================

class UserController extends Controller
{
    public function store(Request $request)
    {
        $subscriptionService = app(SubscriptionService::class);
        $tenant = tenancy()->tenant;
        $currentUserCount = User::count();
        
        // Check if within limit
        if (!$subscriptionService->isWithinLimit($tenant, 'max_users', $currentUserCount)) {
            $limit = $subscriptionService->getLimit($tenant, 'max_users');
            
            return back()->with('error', 
                "You have reached your user limit ($limit users). Upgrade your plan to add more users."
            );
        }
        
        // Create user
        User::create($request->all());
        
        return redirect()->route('users.index')->with('success', 'User created successfully');
    }
}

// ============================================================================
// EXAMPLE 9: Checking subscription status programmatically
// ============================================================================

class DashboardController extends Controller
{
    public function index()
    {
        $subscriptionService = app(SubscriptionService::class);
        $tenant = tenancy()->tenant;
        
        // Get subscription status
        $status = $subscriptionService->getSubscriptionStatus($tenant);
        
        // Show warning if payment is due soon
        if ($status['status'] === 'past_due' && $status['days_until_suspension']) {
            $daysLeft = $status['days_until_suspension'];
            flash()->warning("Payment overdue! Your service will be suspended in $daysLeft days.");
        }
        
        // Get current plan
        $plan = $tenant->plan;
        
        return view('dashboard', [
            'status' => $status,
            'plan' => $plan,
        ]);
    }
}

// ============================================================================
// EXAMPLE 10: Manual module/feature checks
// ============================================================================

class InventoryController extends Controller
{
    public function import(Request $request)
    {
        $subscriptionService = app(SubscriptionService::class);
        $tenant = tenancy()->tenant;
        
        // Check if multi-branch feature is available
        if ($subscriptionService->hasFeatureAccess($tenant, 'multi_branch')) {
            // Import with branch assignment
            return $this->importWithBranches($request);
        } else {
            // Simple import without branches
            return $this->simpleImport($request);
        }
    }
    
    private function importWithBranches($request)
    {
        // Branch-aware import logic
    }
    
    private function simpleImport($request)
    {
        // Simple import logic
    }
}

// ============================================================================
// EXAMPLE 11: Real Business Scenarios
// ============================================================================

// Business X (Starter Plan - Mama Pima General Shop)
Route::get('/pos/sell', function () {
    // ✅ Can access - POS is in Starter plan
    return view('pos.terminal');
})->middleware(['check.subscription', 'check.module:pos']);

Route::get('/hr/employees', function () {
    // ❌ BLOCKED - HR not in Starter plan
    // Will redirect to upgrade page
    return view('hr.employees');
})->middleware(['check.subscription', 'check.module:hr']);

// Business Y (Growth Plan - Nairobi Tech Solutions)
Route::get('/crm/customers', function () {
    // ✅ Can access - CRM in Growth plan
    return view('crm.customers');
})->middleware(['check.subscription', 'check.module:crm']);

Route::get('/loyalty/dashboard', function () {
    // ✅ Can access - Loyalty in Growth plan
    return view('loyalty.dashboard');
})->middleware(['check.subscription', 'check.feature:loyalty_program']);

Route::get('/payroll/process', function () {
    // ❌ BLOCKED - Payroll only in Enterprise
    return view('payroll.process');
})->middleware(['check.subscription', 'check.module:payroll']);

// Business Z (Enterprise Plan - Kenya Enterprise Group)
Route::get('/api/v1/products', function () {
    // ✅ Can access - API access in Enterprise
    return response()->json(Product::all());
})->middleware(['check.subscription', 'check.feature:api_access']);

Route::get('/finance/reports', function () {
    // ✅ Can access - Finance in Enterprise
    return view('finance.reports');
})->middleware(['check.subscription', 'check.module:finance']);

// ============================================================================
// EXAMPLE 12: Payment suspension handling
// ============================================================================

Route::post('/subscription/payment', function (Request $request) {
    $subscriptionService = app(SubscriptionService::class);
    $tenant = tenancy()->tenant;
    $plan = $tenant->plan;
    
    // Validate payment amount
    $validated = $request->validate([
        'amount' => 'required|numeric|min:' . $plan->price,
        'mpesa_code' => 'required|string',
    ]);
    
    // Process payment
    if ($subscriptionService->processPayment($tenant, $validated['amount'])) {
        return redirect('/dashboard')->with('success', 
            'Payment successful! Your subscription is now active.'
        );
    } else {
        return back()->with('error', 'Payment failed. Please try again.');
    }
});

// ============================================================================
// SUMMARY OF PROTECTION LEVELS
// ============================================================================

/*
STARTER PLAN (KES 2,500/month)
✅ /pos/* - POS Terminal
✅ /inventory/* - Stock Management
❌ /hr/* - Human Resources (Need Growth+)
❌ /payroll/* - Payroll (Need Enterprise)
❌ /crm/* - Customer Management (Need Growth+)
❌ /api/* - API Access (Need Enterprise)

GROWTH PLAN (KES 7,500/month)
✅ Everything in Starter +
✅ /hr/* - Human Resources
✅ /crm/* - Customer Management
✅ /sales/* - Sales Management
✅ /purchasing/* - Procurement
✅ /analytics/* - Business Analytics
✅ /loyalty/* - Loyalty Program
❌ /payroll/* - Payroll (Need Enterprise)
❌ /finance/* - Finance Module (Need Enterprise)
❌ /api/* - API Access (Need Enterprise)

ENTERPRISE PLAN (KES 20,000/month)
✅ EVERYTHING - No restrictions
✅ /payroll/* - Full Payroll System
✅ /finance/* - Advanced Finance
✅ /api/* - Full API Access
✅ Unlimited users, products, customers
*/
