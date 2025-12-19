<?php

namespace Modules\HR\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\HR\Services\PayrollService;
use Modules\HR\Services\LeaveService;
use Illuminate\Database\Eloquent\Relations\Relation;

class HRServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PayrollService::class, function ($app) {
            return new PayrollService();
        });

        $this->app->singleton(LeaveService::class, function ($app) {
            return new LeaveService();
        });
    }

    public function boot(): void
    {
        Relation::morphMap([
            'employee' => 'Modules\HR\Models\Employee',
            'department' => 'Modules\HR\Models\Department',
            'role' => 'Modules\HR\Models\Role',
            'leave_request' => 'Modules\HR\Models\LeaveRequest',
            'leave_type' => 'Modules\HR\Models\LeaveType',
            'payroll_record' => 'Modules\HR\Models\PayrollRecord',
            'payroll_period' => 'Modules\HR\Models\PayrollPeriod',
        ]);

        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
    }
}
