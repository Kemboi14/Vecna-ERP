<?php

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Core\Support\Plan;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware: "feature:finance" aborts when the module is not in the tenant's plan.
 */
class CheckFeatureAccess
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        abort_unless(Plan::allows($feature), 403, "Your current plan does not include {$feature}. Upgrade to unlock it.");

        return $next($request);
    }
}
