<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\LandingPageController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\TenantSelectionController;
use App\Http\Controllers\WebhookController;

// Landing page routes
Route::get('/', [LandingPageController::class, 'index']);

// Authentication routes
Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
Route::post('/register', [RegisteredUserController::class, 'store'])->name('register.store');

Route::get('/test', function () {
    return 'Test route working!';
});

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
