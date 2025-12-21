<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// SaaS Billing Automation
Schedule::command('saas:generate-invoices')->dailyAt('00:00'); // Generate invoices at midnight
Schedule::command('saas:suspend-overdue-tenants')->dailyAt('02:00'); // Check overdue payments at 2am
