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
        $this->assertEquals(70000, $payroll['earnings']['total_allowances']);
        $this->assertEquals(70000, $payroll['earnings']['gross_pay']);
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
        ]);

        $leaveType = LeaveType::create([
            'name' => 'Annual Leave',
            'code' => 'ANNUAL',
            'days_allowed_per_year' => 21,
            'is_paid' => true,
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
        $this->assertEquals(4, $leaveRequest->days_requested);
    }

    public function test_leave_service_validates_leave_balance()
    {
        $employee = Employee::create([
            'first_name' => 'Bob',
            'last_name' => 'Wilson',
            'employee_number' => 'EMP004',
        ]);

        $leaveType = LeaveType::create([
            'name' => 'Sick Leave',
            'code' => 'SICK',
            'days_allowed_per_year' => 10,
            'is_paid' => true,
        ]);

        // Create existing leave requests that use up balance
        LeaveRequest::create([
            'employee_id' => $employee->id,
            'leave_type_id' => $leaveType->id,
            'start_date' => '2024-01-01',
            'end_date' => '2024-01-05',
            'days_requested' => 5,
            'status' => 'approved',
            'approved_at' => now(),
        ]);

        $leaveData = [
            'employee_id' => $employee->id,
            'leave_type_id' => $leaveType->id,
            'start_date' => '2024-06-01',
            'end_date' => '2024-06-03',
            'reason' => 'Medical emergency',
        ];

        $this->expectException(\InvalidArgumentException::class);
        $this->leaveService->requestLeave($leaveData);
    }

    public function test_leave_service_can_approve_leave()
    {
        $leaveRequest = LeaveRequest::create([
            'start_date' => '2024-06-01',
            'end_date' => '2024-06-05',
            'days_requested' => 3,
            'status' => 'pending',
        ]);

        $approvedRequest = $this->leaveService->approveLeaveRequest($leaveRequest->id, []);

        $this->assertEquals('approved', $approvedRequest->status);
        $this->assertNotNull($approvedRequest->approved_at);
    }

    public function test_payslip_service_generates_pdf_content()
    {
        $employee = Employee::create([
            'first_name' => 'Test',
            'last_name' => 'Employee',
            'employee_number' => 'EMP005',
            'basic_salary' => 75000,
            'tax_pin' => 'A123456B',
            'nhif_number' => 'NHIF123456',
            'bank_name' => 'Equity Bank',
            'bank_account_number' => '1234567890',
        ]);

        $payrollRecord = PayrollRecord::create([
            'employee_id' => $employee->id,
            'basic_salary' => 75000,
            'housing_allowance' => 10000,
            'transport_allowance' => 5000,
            'gross_pay' => 90000,
            'paye_tax' => 15000,
            'nhif_deduction' => 1700,
            'nssf_deduction' => 2400,
            'net_pay' => 70900,
        ]);

        $payslipData = $this->payslipService->generatePayslip($payrollRecord);

        $this->assertIsArray($payslipData);
        $this->assertArrayHasKey('employee_info', $payslipData);
        $this->assertArrayHasKey('earnings', $payslipData);
        $this->assertArrayHasKey('deductions', $payslipData);
        $this->assertArrayHasKey('summary', $payslipData);
        $this->assertEquals('Test Employee', $payslipData['employee_info']['name']);
        $this->assertEquals('70,900.00', $payslipData['summary']['net_pay']);
    }

    public function test_employee_model_relationships()
    {
        $department = Department::create(['name' => 'IT', 'code' => 'IT']);
        $role = Role::create(['name' => 'Developer', 'code' => 'DEV']);

        $employee = Employee::create([
            'first_name' => 'Developer',
            'last_name' => 'Test',
            'department_id' => $department->id,
            'role_id' => $role->id,
        ]);

        $this->assertInstanceOf(Department::class, $employee->department);
        $this->assertInstanceOf(Role::class, $employee->role);
        $this->assertEquals('IT', $employee->department->name);
        $this->assertEquals('Developer', $employee->role->name);
    }

    public function test_employee_model_scopes()
    {
        Employee::create(['first_name' => 'Active', 'is_active' => true]);
        Employee::create(['first_name' => 'Inactive', 'is_active' => false]);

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
        $this->actingAs($this->createUser(['tenant_id' => 1]));
        
        $employee1 = Employee::create([
            'first_name' => 'Tenant1',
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
