<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Services\TenantSubscriptionService;

class CheckFeatureAccess
{
    protected $subscriptionService;

    public function __construct(TenantSubscriptionService $subscriptionService)
    {
        $this->subscriptionService = $subscriptionService;
    }

    /**
     * Handle an incoming request.
     *
     * @param string $feature Feature to check (e.g., 'access_to_analytics', 'access_to_api')
     */
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $tenant = tenant();

        if (!$tenant) {
            return redirect()->route('login')->with('error', 'No tenant context found');
        }

        // Check if tenant has access to this feature
        if (!$this->subscriptionService->hasFeatureAccess($tenant, $feature)) {
            $featureNames = [
                'access_to_analytics' => 'Advanced Analytics',
                'access_to_api' => 'API Access',
                'access_to_mobile_app' => 'Mobile App',
            ];

            $featureName = $featureNames[$feature] ?? $feature;
            
            return redirect()->back()->with('error', "Your current plan does not include access to {$featureName}. Please upgrade to Silver or Gold plan.");
        }

        return $next($request);
    }
}
