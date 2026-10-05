<?php

use Illuminate\Support\Facades\Route;
use Modules\POS\Http\Controllers\MpesaCallbackController;
use Modules\POS\Http\Controllers\ReceiptController;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

// Safaricom STK Push results: public (no session, no CSRF), authenticated by the URL token.
Route::middleware(['api', InitializeTenancyByDomain::class, PreventAccessFromCentralDomains::class])
    ->post('/pos/mpesa/stk-callback/{token}', MpesaCallbackController::class)
    ->name('pos.mpesa.stk-callback');

Route::middleware(['web', InitializeTenancyByDomain::class, PreventAccessFromCentralDomains::class, 'auth'])
    ->prefix('app/pos')
    ->name('pos.')
    ->group(function () {
        Route::get('/receipts/{sale}', ReceiptController::class)->whereNumber('sale')->name('receipt');
    });
