<?php

use Illuminate\Support\Facades\Route;
use Modules\Finance\Http\Controllers\MpesaC2bController;

/*
| Public M-Pesa C2B callbacks (Safaricom → workspace). Loaded by FinanceServiceProvider with the
| 'api' middleware group plus domain tenancy: no session, no CSRF, no authentication; the token in
| the URL is checked against the workspace setting "mpesa.c2b_token".
*/

Route::prefix('api/mpesa/c2b')->name('finance.mpesa.c2b.')->group(function () {
    Route::post('validation/{token}', [MpesaC2bController::class, 'validation'])->name('validation');
    Route::post('confirmation/{token}', [MpesaC2bController::class, 'confirmation'])->name('confirmation');
});
