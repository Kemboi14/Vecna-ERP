<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

/*
|--------------------------------------------------------------------------
| Tenant Routes
|--------------------------------------------------------------------------
|
| Here you can register the tenant routes for your application.
| These routes are loaded by the TenantRouteServiceProvider.
|
| Feel free to customize them however you want. Good luck!
|
*/

Route::middleware([
    'web',
    InitializeTenancyByDomain::class,
    PreventAccessFromCentralDomains::class,
])->group(function () {
    // Simple test route for debugging
    Route::get('/test', function () {
        return 'Tenant test route working!';
    });
    
    Route::get('/dashboard', function () {
        return view('tenant.dashboard', [
            'tenant' => tenant(),
        ]);
    })->name('tenant.dashboard');
    
    // Authentication routes for tenants
    Route::middleware(['auth'])->group(function () {
        // Add tenant-specific routes here
        Route::get('/profile', function () {
            return view('tenant.profile');
        })->name('tenant.profile');
    });
});
