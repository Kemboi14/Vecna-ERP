<?php

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceSubscriptionReadOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = tenant();

        if (!$tenant) {
            return $next($request);
        }

        if (!method_exists($tenant, 'isWritable') || $tenant->isWritable()) {
            return $next($request);
        }

        if ($request->isMethodSafe() || $request->isMethod('OPTIONS')) {
            return $next($request);
        }

        abort(403, 'Your workspace is in read-only mode. Please update your subscription to continue.');
    }
}
