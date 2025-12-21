<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Core\Services\SubscriptionService;
use Symfony\Component\HttpFoundation\Response;

class CheckModuleAccess
{
    protected SubscriptionService $subscriptionService;

    public function __construct(SubscriptionService $subscriptionService)
    {
        $this->subscriptionService = $subscriptionService;
    }

    /**
     * Handle an incoming request.
     *
     * @param  string  $module  The module to check access for (e.g., 'hr', 'payroll', 'crm')
     */
    public function handle(Request $request, Closure $next, string $module): Response
    {
        $tenant = tenancy()->tenant;

        if (!$tenant) {
            abort(403, 'No active tenant found.');
        }

        // Check if tenant has access to this module
        if (!$this->subscriptionService->hasModuleAccess($tenant, $module)) {
            $plan = $tenant->plan;
            
            return response()->view('errors.module-access-denied', [
                'module' => ucfirst($module),
                'current_plan' => $plan?->name ?? 'None',
                'tenant' => $tenant,
            ], 403);
        }

        return $next($request);
    }
}
