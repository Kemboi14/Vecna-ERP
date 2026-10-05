<?php

declare(strict_types=1);

use App\Http\Controllers\Tenant\WelcomeController;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

/*
|--------------------------------------------------------------------------
| Workspace routes
|--------------------------------------------------------------------------
| Served on tenant domains ({slug}.{suffix}). The application itself is the Filament
| panel at /app; modules register their own document routes (PDFs, callbacks).
*/

Route::middleware([
    InitializeTenancyByDomain::class,
    PreventAccessFromCentralDomains::class,
    'web',
])->group(function () {
    Route::redirect('/', '/app');

    Route::get('/auth/welcome', WelcomeController::class)->middleware('throttle:login')->name('tenant.welcome');
});
