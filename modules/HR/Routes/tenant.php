<?php

use Illuminate\Support\Facades\Route;
use Modules\HR\Http\Controllers\PayrollDocumentController;

// Loaded by HRServiceProvider with prefix "app/hr", name "hr." and tenant + auth middleware.

Route::get('payslips/{payslip}/pdf', [PayrollDocumentController::class, 'payslip'])->name('payslips.pdf');
Route::get('payroll-runs/{run}/payslips.pdf', [PayrollDocumentController::class, 'runPayslips'])->name('payroll-runs.payslips');
Route::get('payroll-runs/{run}/reports/{report}.csv', [PayrollDocumentController::class, 'report'])
    ->where('report', 'p10|nssf|shif|housing_levy|net_pay_bank|net_pay_mpesa')
    ->name('payroll-runs.report');
