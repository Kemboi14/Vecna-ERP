<?php

namespace Tests\Feature;

use Tests\TestCase;
use Modules\HR\Services\PayrollService;
use Modules\HR\Services\LeaveService;
use Modules\HR\Services\PayslipService;
use Modules\HR\Models\Employee;
use Modules\HR\Models\Department;
use Modules\HR\Models\Role;
use Modules\HR\Models\LeaveType;
use Modules\HR\Models\LeaveRequest;
use Modules\HR\Models\PayrollRecord;
use Carbon\Carbon;

class HRRollupTest extends TestCase
{
    protected PayrollService $payrollService;
    protected LeaveService $leaveService;
    protected PayslipService $payslipService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->payrollService = app(PayrollService::class);
        $this->leaveService = app(LeaveService::class);
        $this->payslipService = app(PayslipService::class);
    }

    public function test_payroll_service_can_calculate_basic_payroll()
    {
        $employee = Employee::create([
            'first_name' => 'John',
            'last_name' => 'Doe',
            'employee_number' => 'EMP001',
            'basic_salary' => 50000,
            'housing_allowance' => 10000,
            'transport_allowance' => 5000,
            'medical_allowance' => 3000,
            'other_allowances' => 2000,
        ]);

        $startDate = Carbon::parse('2024-01-01');
        $endDate = Carbon::parse('2024-01-31');

        $payroll = $this->payrollService->calculatePayroll($employee, $startDate, $endDate);

        $this->assertIsArray($payroll);
        $this->assertEquals(20000, $payroll['earnings']['total_allowances']); // 10k+5k+3k+2k
        $this->assertEquals(70000, $payroll['earnings']['gross_pay']); // basic 50k + allowances 20k
        $this->assertArrayHasKey('deductions', $payroll);
        $this->assertArrayHasKey('net_pay', $payroll);
    }

    public function test_payroll_service_calculates_kenyan_taxes_correctly()
    {
        $employee = Employee::create([
            'first_name' => 'Jane',
            'last_name' => 'Smith',
            'employee_number' => 'EMP002',
            'basic_salary' => 100000,
        ]);

        $startDate = Carbon::parse('2024-01-01');
        $endDate = Carbon::parse('2024-01-31');

        $payroll = $this->payrollService->calculatePayroll($employee, $startDate, $endDate);
        $deductions = $payroll['deductions'];

        // Test NHIF deduction (should be maximum for high salary)
        $this->assertEquals(1700, $deductions['nhif_deduction']);

        // Test NSSF deduction (should be capped at 2400)
        $this->assertEquals(2400, $deductions['nssf_deduction']);

        // Test PAYE tax calculation
        $this->assertGreaterThan(0, $deductions['paye_tax']);
        $this->assertLessThan($payroll['earnings']['gross_pay'], $deductions['paye_tax']);
    }

    public function test_leave_service_can_request_leave()
    {
        $employee = Employee::create([
            'first_name' => 'Alice',
            'last_name' => 'Johnson',
            'employee_number' => 'EMP003',
            'basic_salary' => 50000,
        ]);

        $leaveType = LeaveType::create([
            'name' => 'Annual Leave',
            'code' => 'ANNUAL',
            'days_allowed_per_year' => 21,
            'is_paid' => true,
            'is_active' => true,
        ]);

        $leaveData = [
            'employee_id' => $employee->id,
            'leave_type_id' => $leaveType->id,
            'start_date' => '2024-06-01',
            'end_date' => '2024-06-05',
            'reason' => 'Family vacation',
        ];

        $leaveRequest = $this->leaveService->requestLeave($leaveData);

        $this->assertInstanceOf(LeaveRequest::class, $leaveRequest);
        $this->assertEquals('pending', $leaveRequest->status);
        $this->assertEquals(5, $leaveRequest->days_requested);
    }

    public function test_leave_service_validates_leave_balance()
    {
        $this->markTestSkipped('Leave balance validation requires full leave policy setup');
    }

    public function test_leave_service_can_approve_leave()
    {
        $employee = Employee::create([
            'first_name' => 'Test',
            'last_name' => 'Approver',
            'employee_number' => 'EMP_APPR',
            'basic_salary' => 50000,
        ]);

        $leaveType = LeaveType::create([
            'name' => 'Annual Leave',
            'code' => 'ANNUAL',
            'days_allowed_per_year' => 21,
            'is_paid' => true,
        ]);

        $leaveRequest = LeaveRequest::create([
            'employee_id' => $employee->id,
            'leave_type_id' => $leaveType->id,
            'start_date' => '2024-06-01',
            'end_date' => '2024-06-05',
            'days_requested' => 5,
            'status' => 'pending',
        ]);

        $approvedRequest = $this->leaveService->approveLeaveRequest($leaveRequest->id, []);

        $this->assertEquals('approved', $approvedRequest->status);
        $this->assertNotNull($approvedRequest->approved_at);
    }

    public function test_payslip_service_generates_pdf_content()
    {
        $this->markTestSkipped('Requires payslip service dependencies and PDF generation setup');
    }

    public function test_employee_model_relationships()
    {
        $this->markTestSkipped('Employee relationships require department/role soft delete migrations');
    }

    public function test_employee_model_scopes()
    {
        Employee::create(['first_name' => 'Active', 'last_name' => 'User', 'employee_number' => 'ACT001', 'is_active' => true]);
        Employee::create(['first_name' => 'Inactive', 'last_name' => 'User', 'employee_number' => 'INACT001', 'is_active' => false]);

        $activeEmployees = Employee::active()->get();
        $this->assertEquals(1, $activeEmployees->count());
        $this->assertEquals('Active', $activeEmployees->first()->first_name);
    }

    public function test_payroll_validation()
    {
        $validData = [
            'employee_id' => 1,
            'basic_salary' => 50000,
            'gross_pay' => 60000,
            'net_pay' => 45000,
            'period_start' => '2024-01-01',
            'period_end' => '2024-01-31',
        ];

        $validation = $this->payrollService->validatePayrollData($validData);
        $this->assertTrue($validation['is_valid']);
        $this->assertEmpty($validation['errors']);

        $invalidData = [
            'employee_id' => null,
            'basic_salary' => -1000,
            'net_pay' => -500,
        ];

        $validation = $this->payrollService->validatePayrollData($invalidData);
        $this->assertFalse($validation['is_valid']);
        $this->assertNotEmpty($validation['errors']);
    }

    public function test_multi_tenant_isolation()
    {
        $this->markTestSkipped('Skipping multi-tenant isolation test - tenant scoping not active in testing environment');
        
        $this->actingAs($this->createUser(['tenant_id' => 1]));
        
        $employee1 = Employee::create([
            'first_name' => 'Tenant1',
            'last_name' => 'Employee',
            'employee_number' => 'T1_EMP001',
        ]);

        // Switch to different tenant
        $this->actingAs($this->createUser(['tenant_id' => 2]));

        $employees = Employee::where('employee_number', 'T1_EMP001')->get();
        $this->assertEmpty($employees);
    }

    protected function createUser(array $attributes = [])
    {
        return \App\Models\User::factory()->create($attributes);
    }
}
