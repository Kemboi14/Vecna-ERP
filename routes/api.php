<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\MpesaCallbackController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

// M-Pesa Callback Routes
Route::post('/mpesa/callback', [MpesaCallbackController::class, 'callback'])->name('api.mpesa.callback');
