<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Modules\Core\Services\SubscriptionService;

/*
| Run the scheduler every minute from cron:
|   * * * * * cd /path/to/vecna && php artisan schedule:run >> /dev/null 2>&1
*/

Artisan::command('vecna:subscriptions', function (SubscriptionService $subscriptions) {
    $result = $subscriptions->enforceLifecycle();
    $this->info("Marked past due: {$result['past_due']}. Suspended: {$result['suspended']}.");
})->purpose('Move unpaid workspaces to past due, then suspend them after the grace period');

Schedule::command('vecna:subscriptions')->dailyAt('00:30')->timezone('Africa/Nairobi')->onOneServer()->withoutOverlapping();

// Per-workspace housekeeping: mark overdue invoices and expire old quotations.
Schedule::call(function () {
    \Modules\Core\Models\Tenant::query()->where('is_active', true)->each(function ($tenant) {
        try {
            $tenant->run(function () {
                app(\Modules\Sales\Services\InvoiceService::class)->refreshOverdue();
                app(\Modules\Sales\Services\QuotationService::class)->expireOverdue();
            });
        } catch (\Modules\Core\Exceptions\WorkspaceReadOnlyException) {
            // Read-only workspaces keep their last statuses until they are reactivated.
        } catch (\Throwable $e) {
            report($e);
        }
    });
})->dailyAt('00:45')->timezone('Africa/Nairobi')->name('sales-daily-status')->onOneServer()->withoutOverlapping();
