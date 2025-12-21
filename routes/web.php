<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\LandingPageController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\TenantSelectionController;
use App\Http\Controllers\WebhookController;
use App\Http\Controllers\TenantOnboardingController;

// Landing page routes
Route::get('/', [LandingPageController::class, 'index']);

// Tenant Onboarding (Public Registration)
Route::prefix('onboarding')->name('onboarding.')->group(function () {
    Route::get('/register', [TenantOnboardingController::class, 'showRegistrationForm'])->name('register');
    Route::post('/register', [TenantOnboardingController::class, 'register'])->name('register.submit');
    Route::get('/payment', [TenantOnboardingController::class, 'showPaymentForm'])->name('payment');
    Route::post('/payment', [TenantOnboardingController::class, 'processPayment'])->name('payment.process');
    Route::get('/complete', [TenantOnboardingController::class, 'complete'])->name('complete');
});

// Authentication routes
Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
Route::post('/register', [RegisteredUserController::class, 'store'])->name('register.store');

Route::get('/test', function () {
    return 'Test route working!';
});

// POS Receipt Print Route
Route::get('/pos/receipt/{sale}', function (\Modules\POS\Models\Sale $sale) {
    $sale->load(['items.product', 'customer', 'user', 'location']);
    return view('pos::receipt', ['sale' => $sale]);
})->name('pos.receipt')->middleware('auth');

// Simple dashboard route for testing
Route::get('/dashboard-simple', function () {
    return 'Dashboard route working!';
});

// Simple dashboard route for testing
Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard')->middleware('web', 'auth');

// Tenant selection route
Route::get('/select-tenant', [TenantSelectionController::class, 'index'])->name('tenant.selection');

// Webhook routes for billing tests
Route::post('/webhooks/stripe', [WebhookController::class, 'stripe']);
Route::post('/webhooks/mpesa', [WebhookController::class, 'mpesa']);
