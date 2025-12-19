<?php

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Core\Models\Tenant;
use Symfony\Component\HttpFoundation\Response;

class TenancyMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $current_next
     */
    public function handle(Request $current_request, Closure $current_next): Response
    {
        $current_host = $current_request->getHost();

        // Find tenant by domain
        $current_tenant = Tenant::where('domain', $current_host)->where('is_active', true)->first();

        if (!$current_tenant) {
            // Option 1: Abort if no tenant found
            // abort(404, 'Tenant not found');

            // Option 2: Allow request if it's a central domain (e.g. admin.vecna.com)
            // For now, let's just use a fallback or abort.
            if ($current_host !== config('app.central_domain')) {
                abort(404, 'Tenant not found.');
            }
        } else {
            // Bind tenant to container
            app()->instance('tenant', $current_tenant);
        }

        return $current_next($current_request);
    }
}
