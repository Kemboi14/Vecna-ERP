<?php

namespace Tests\Feature\HR;

use Modules\HR\Models\Department;
use Modules\HR\Models\Employee;
use Modules\HR\Services\EmployeeService;
use Modules\HR\Services\PayrollService;
use Tests\TestCase;

/**
 * Renders the HR Filament screens and document downloads over HTTP on the tenant domain.
 * Runs every module's migrations because panel navigation queries other modules' tables.
 */
class HRScreensTest extends TestCase
{
    protected ?array $tenantModules = null;

    protected function url(string $path): string
    {
        return 'http://' . $this->tenant()->domains()->value('domain') . $path;
    }

    public function test_screens_and_downloads_render(): void
    {
        $this->enterTenant();
        $department = Department::create(['name' => 'Operations']);
        $employee = app(EmployeeService::class)->create([
            'first_name' => 'Mary', 'last_name' => 'Njeri', 'hire_date' => '2025-01-01', 'basic_salary' => 60000,
            'department_id' => $department->id, 'kra_pin' => 'A111111111B', 'payment_method' => 'mpesa', 'mpesa_phone' => '0722000000',
        ]);
        $run = app(PayrollService::class)->createRun('2026-03');
        $payslip = $run->payslips()->firstOrFail();

        foreach (['/app/employees/create', "/app/employees/{$employee->id}/edit", '/app/leave-requests/create', "/app/payroll-runs/{$run->id}"] as $path) {
            $this->get($this->url($path))->assertOk();
        }

        $this->get($this->url("/app/payroll-runs/{$run->id}"))->assertSee($run->number)->assertSee('Approve');

        $pdf = $this->get($this->url("/app/hr/payslips/{$payslip->id}/pdf"))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $this->get($this->url("/app/hr/payroll-runs/{$run->id}/payslips.pdf"))->assertOk();

        $csv = $this->get($this->url("/app/hr/payroll-runs/{$run->id}/reports/p10.csv"))->assertOk();
        $this->assertStringContainsString('A111111111B', $csv->getContent());
        $this->get($this->url("/app/hr/payroll-runs/{$run->id}/reports/net_pay_mpesa.csv"))->assertOk()->assertSee('254722000000');

        if (extension_loaded('intl')) {
            foreach (['/app/employees', '/app/departments', '/app/job-titles', '/app/leave-types', '/app/leave-requests', '/app/payroll-runs'] as $path) {
                $this->get($this->url($path))->assertOk();
            }
        }
    }

    public function test_viewer_cannot_download_payslips(): void
    {
        $this->enterTenant();
        $employee = app(EmployeeService::class)->create(['first_name' => 'X', 'last_name' => 'Y', 'hire_date' => '2025-01-01', 'basic_salary' => 30000]);
        $run = app(PayrollService::class)->createRun('2026-03');
        $viewer = \App\Models\User::create(['name' => 'Viewer', 'email' => 'v@example.test', 'password' => 'secret-password']);
        $viewer->assignRole('Viewer');
        $this->actingAs($viewer);

        $this->get($this->url("/app/hr/payroll-runs/{$run->id}/reports/p10.csv"))->assertForbidden();
        $this->get($this->url('/app/hr/payslips/' . $run->payslips()->value('id') . '/pdf'))->assertForbidden();

        // Linked employee may download their own payslip.
        $employee->forceFill(['user_id' => $viewer->id])->save();
        $this->get($this->url('/app/hr/payslips/' . $run->payslips()->value('id') . '/pdf'))->assertOk();
    }
}
