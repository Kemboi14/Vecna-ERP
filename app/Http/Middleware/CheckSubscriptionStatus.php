<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Core\Services\SubscriptionService;
use Symfony\Component\HttpFoundation\Response;

class CheckSubscriptionStatus
{
    protected SubscriptionService $subscriptionService;

    public function __construct(SubscriptionService $subscriptionService)
    {
        $this->subscriptionService = $subscriptionService;
    }

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = tenancy()->tenant;

        if (!$tenant) {
            return redirect()->route('filament.admin.auth.login')
                ->with('error', 'No active tenant found.');
        }

        // Check if subscription is active
        if (!$this->subscriptionService->isSubscriptionActive($tenant)) {
            $status = $this->subscriptionService->getSubscriptionStatus($tenant);
            
            return $this->handleInactiveSubscription($status, $tenant);
        }

        return $next($request);
    }

    /**
     * Handle inactive subscription
     */
    protected function handleInactiveSubscription(array $status, $tenant): Response
    {
        $subscriptionStatus = $status['status'];

        if ($subscriptionStatus === 'suspended') {
            return response()->view('errors.subscription-suspended', [
                'tenant' => $tenant,
                'status' => $status,
            ], 403);
        }

        if ($subscriptionStatus === 'past_due') {
            $daysLeft = $status['days_until_suspension'] ?? 0;
            
            return response()->view('errors.payment-required', [
                'tenant' => $tenant,
                'status' => $status,
                'days_left' => $daysLeft,
            ], 402);
        }

        if ($subscriptionStatus === 'canceled') {
            return response()->view('errors.subscription-canceled', [
                'tenant' => $tenant,
                'status' => $status,
            ], 403);
        }

        // Default: redirect to subscription page
        return redirect()->route('subscription.manage')
            ->with('error', 'Your subscription is not active.');
    }
}
