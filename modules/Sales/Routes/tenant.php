<?php

use Illuminate\Support\Facades\Route;
use Modules\Sales\Http\Controllers\DocumentPdfController;

/*
| Sales document PDFs (tenant domains). Prefix: /app/sales/documents, names: sales.pdf.*
| Add ?download=1 to download instead of viewing in the browser.
*/

Route::middleware('can:sales.view')->controller(DocumentPdfController::class)->group(function () {
    Route::get('invoices/{invoice}/pdf', 'invoice')->name('pdf.invoice');
    Route::get('quotations/{quotation}/pdf', 'quotation')->name('pdf.quotation');
    Route::get('credit-notes/{creditNote}/pdf', 'creditNote')->name('pdf.credit-note');
    Route::get('receipts/{receipt}/pdf', 'receipt')->name('pdf.receipt');
    Route::get('customers/{customer}/statement', 'statement')->name('pdf.statement');
});
