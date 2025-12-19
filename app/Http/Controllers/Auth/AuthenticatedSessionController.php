<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Stancl\Tenancy\Facades\Tenancy;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create()
    {
        try {
            return view('auth.login');
        } catch (\Throwable $e) {
            \Log::error('Login view error: ' . $e->getMessage());
            abort(500, 'Login page error: ' . $e->getMessage());
        }
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request)
    {
        $request->authenticate();

        $request->session()->regenerate();

        $user = Auth::user();

        // Check if user is super admin
        if ($user->hasRole('Super Admin')) {
            return redirect()->to('http://admin.vecna.test/admin');
        }

        // Get user's tenants
        $tenants = $user->tenants;

        if ($tenants->isEmpty()) {
            Auth::logout();
            return redirect()->route('login')
                ->with('error', 'No tenant access found. Please contact your administrator.');
        }

        // If user has only one tenant, redirect directly
        if ($tenants->count() === 1) {
            $tenant = $tenants->first();
            // For now, redirect to a simple dashboard page
            return redirect('http://localhost:8002/dashboard');
        }

        // If user has multiple tenants, show selection page
        return redirect('http://localhost:8002/select-tenant');
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request)
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
