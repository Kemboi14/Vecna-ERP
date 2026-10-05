<?php

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restricts central routes (landing, sign-up, super admin) to central domains.
 */
class EnsureCentralDomain
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(in_array($request->getHost(), config('tenancy.central_domains', []), true), 404);

        return $next($request);
    }
}
