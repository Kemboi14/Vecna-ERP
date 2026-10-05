<?php

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Core\Exceptions\WorkspaceReadOnlyException;
use Modules\Core\Models\Tenant;
use Symfony\Component\HttpFoundation\Response;

/**
 * Soft-locks a workspace whose subscription is not in good standing.
 *
 * Plain HTTP writes are rejected here. Livewire/Filament requests are always POST
 * (even for sorting and paging), so they are allowed through and actual data
 * changes are blocked at the model layer (see TenancyServiceProvider::guardReadOnly).
 */
class EnforceSubscriptionReadOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = tenant();

        if (! $tenant instanceof Tenant || $tenant->isWritable()) {
            return $next($request);
        }

        if ($request->isMethodSafe() || $request->is('livewire/*') || $request->routeIs('filament.app.auth.*')) {
            return $next($request);
        }

        throw new WorkspaceReadOnlyException($tenant->readOnlyReason());
    }
}
