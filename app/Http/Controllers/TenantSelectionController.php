<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TenantSelectionController extends Controller
{
    /**
     * Display the tenant selection view.
     */
    public function index()
    {
        $user = Auth::user();
        $tenants = $user->tenants()->with('domains')->get();

        if ($tenants->isEmpty()) {
            return redirect()->route('login')
                ->with('error', 'No tenant access found. Please contact your administrator.');
        }

        if ($tenants->count() === 1) {
            $tenant = $tenants->first();
            $domain = $tenant->domains->first()?->domain ?? $tenant->id . '.vecna.test';
            return redirect()->to("http://{$domain}/dashboard");
        }

        return view('auth.select-tenant', compact('tenants'));
    }

    /**
     * Handle tenant selection.
     */
    public function select(Request $request)
    {
        $request->validate([
            'tenant_id' => ['required', 'string'],
        ]);

        $user = Auth::user();
        $tenant = $user->tenants()->where('tenants.id', $request->tenant_id)->first();

        if (!$tenant) {
            return redirect()->back()
                ->with('error', 'Invalid tenant selection.');
        }

        $domain = $tenant->domains->first()?->domain ?? $tenant->id . '.vecna.test';
        
        return redirect()->to("http://{$domain}/dashboard");
    }
}
