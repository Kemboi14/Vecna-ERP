<?php

use Illuminate\Support\Facades\Route;
use Modules\Purchasing\Http\Controllers\PurchasingDocumentController;

/*
| Purchasing document downloads (tenant domain, signed-in users with purchasing.view).
| Loaded by PurchasingServiceProvider under the prefix "app/purchasing" and name "purchasing.".
*/

Route::middleware('can:purchasing.view')->group(function () {
    Route::get('purchase-orders/{id}/pdf', [PurchasingDocumentController::class, 'purchaseOrder'])
        ->whereNumber('id')->name('purchase-orders.pdf');

    Route::get('payments/{id}/remittance', [PurchasingDocumentController::class, 'remittance'])
        ->whereNumber('id')->name('payments.remittance');
});
