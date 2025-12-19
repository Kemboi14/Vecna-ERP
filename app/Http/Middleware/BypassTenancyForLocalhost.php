<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class BypassTenancyForLocalhost
{
    public function handle(Request $request, Closure $next)
    {
        // Bypass tenancy middleware for localhost development
        if (in_array($request->getHost(), ['127.0.0.1', 'localhost'])) {
            return $next($request);
        }
        
        return $next($request);
    }
}
