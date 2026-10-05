<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Billing\MpesaWebhookController;
use App\Http\Controllers\Billing\StripeWebhookController;
use App\Http\Controllers\LandingPageController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Central routes
|--------------------------------------------------------------------------
| Served only on the central domains (config tenancy.central_domains): public site,
| sign-up, workspace finder and billing webhooks. The platform admin panel is at /admin
| (Filament). Workspace routes are in routes/tenant.php.
*/

foreach (config('tenancy.central_domains') as $domain) {
    Route::domain($domain)->middleware('web')->group(function () {
        Route::get('/', [LandingPageController::class, 'index'])->name('landing');
        Route::get('/pricing', [LandingPageController::class, 'pricing'])->name('pricing');
        Route::get('/features', [LandingPageController::class, 'features'])->name('features');

        Route::middleware('guest')->group(function () {
            Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
            Route::post('/register', [RegisteredUserController::class, 'store'])->middleware('throttle:register')->name('register.store');

            Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
            Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:login')->name('login.store');
            Route::post('/login/workspace', [AuthenticatedSessionController::class, 'workspace'])->middleware('throttle:login')->name('login.workspace');
            Route::post('/login/email', [AuthenticatedSessionController::class, 'email'])->middleware('throttle:login')->name('login.email');
        });

        Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

        // Billing webhooks (no session / CSRF: see bootstrap/app.php).
        Route::post('/webhooks/mpesa/{secret}', MpesaWebhookController::class)->middleware('throttle:webhooks')->name('webhooks.mpesa');
        Route::post('/webhooks/stripe', StripeWebhookController::class)->middleware('throttle:webhooks')->name('webhooks.stripe');
    });
}
