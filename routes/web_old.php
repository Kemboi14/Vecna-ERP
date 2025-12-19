<?php

use Inertia\Inertia;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\LandingPageController;
use App\Http\Controllers\TenantSelectionController;

// Test route for debugging
Route::get('/test', function () {
    return 'Hello World - Routes are working!';
});

// Simple test for landing page
Route::get('/simple', function () {
    return 'Simple landing page test';
});

// Test with new controller
Route::get('/test-controller', [TestController::class, 'index']);

// Root route with explicit controller method
Route::get('/', function () {
    return response()->json([
        'message' => 'Root route working!',
        'time' => now(),
        'status' => 'success'
    ]);
})->name('landing.fallback');
Route::get('/pricing', [LandingPageController::class, 'pricing'])->name('pricing.fallback');
Route::get('/features', [LandingPageController::class, 'features'])->name('features.fallback');
Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login.fallback');
Route::post('/login', [AuthenticatedSessionController::class, 'store']);
Route::post('/logout', [AuthenticatedSessionController::class, 'destroy']);
Route::get('/register', [RegisteredUserController::class, 'create']);
Route::post('/register', [RegisteredUserController::class, 'store']);

// Landing page routes (central domains only)
Route::group(['domain' => 'vecna.test'], function () {
    // Authentication routes
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('auth.rate-limit:5,1');
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    
    // Registration routes
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])->middleware('auth.rate-limit:3,15');
    
    // Tenant selection for multi-tenant users
    Route::get('/select-tenant', [TenantSelectionController::class, 'index'])->name('tenant.selection');
    Route::post('/select-tenant', [TenantSelectionController::class, 'select'])->name('tenant.select');
});

// Admin panel routes
Route::domain('admin.vecna.test')->middleware(['auth', 'role:Super Admin'])->group(function () {
    Route::get('/', function () {
        return redirect()->to('/admin');
    });
});

Route::get('/', [LandingPageController::class, 'index'])->name('landing.fallback');
Route::get('/pricing', [LandingPageController::class, 'pricing'])->name('pricing.fallback');
Route::get('/features', [LandingPageController::class, 'features'])->name('features.fallback');

// Webhook routes (keep existing)
Route::post('/webhooks/stripe', [\App\Http\Controllers\Billing\StripeWebhookController::class, '__invoke']);
Route::post('/webhooks/mpesa', [\App\Http\Controllers\Billing\MpesaWebhookController::class, '__invoke']);