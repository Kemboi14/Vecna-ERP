<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckTenantSubscription
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next, string $requiredPlan = null): Response
    {
        $tenant = tenant();

        if (!$tenant) {
            return redirect()->route('login')->with('error', 'No tenant context found');
        }

        // Check if tenant subscription is active
        if ($tenant->subscription_status === 'suspended') {
            return redirect()->route('subscription.suspended')
                ->with('error', 'Your subscription has been suspended. ' . ($tenant->suspension_reason ?? 'Please contact support.'));
        }

        if ($tenant->subscription_status === 'cancelled') {
            return redirect()->route('subscription.cancelled')
                ->with('error', 'Your subscription has been cancelled. Please renew to continue.');
        }

        // Check if tenant subscription has expired
        if ($tenant->next_payment_due && $tenant->next_payment_due->addDays($tenant->payment_grace_days)->isPast()) {
            return redirect()->route('subscription.overdue')
                ->with('error', 'Your subscription payment is overdue. Please pay to continue using the system.');
        }

        // Check if specific plan is required
        if ($requiredPlan) {
            $planHierarchy = ['bronze' => 1, 'silver' => 2, 'gold' => 3];
            $tenantPlanLevel = $planHierarchy[$tenant->subscription_plan] ?? 0;
            $requiredPlanLevel = $planHierarchy[$requiredPlan] ?? 0;

            if ($tenantPlanLevel < $requiredPlanLevel) {
                return redirect()->back()->with('error', "This feature requires a {$requiredPlan} subscription or higher. You are currently on {$tenant->subscription_plan} plan.");
            }
        }

        return $next($request);
    }
}
