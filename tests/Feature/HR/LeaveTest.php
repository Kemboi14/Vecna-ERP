<?php

namespace Tests\Feature\HR;

use Modules\Core\Services\Settings;
use Modules\HR\Exceptions\HRException;
use Modules\HR\Models\Employee;
use Modules\HR\Models\LeaveRequest;
use Modules\HR\Models\LeaveType;
use Modules\HR\Services\EmployeeService;
use Modules\HR\Services\LeaveService;
use Modules\HR\Support\KenyaHolidays;
use Tests\TestCase;

class LeaveTest extends TestCase
{
    protected ?array $tenantModules = ['Inventory', 'Finance', 'CRM', 'HR'];

    protected function employee(array $attributes = []): Employee
    {
        return app(EmployeeService::class)->create($attributes + [
            'first_name' => 'Wanjiku', 'last_name' => 'Kamau', 'gender' => 'female',
            'hire_date' => '2024-01-01', 'basic_salary' => 50000, 'kra_pin' => 'A123456789B',
        ]);
    }

    protected function annual(): LeaveType
    {
        return LeaveType::query()->where('code', 'annual')->firstOrFail();
    }

    public function test_public_holidays_include_easter_and_sunday_observance(): void
    {
        $h2026 = KenyaHolidays::forYear(2026);
        $this->assertSame('Good Friday', $h2026['2026-04-03']);
        $this->assertSame('Easter Monday', $h2026['2026-04-06']);

        // 2022: Christmas on Sunday; Boxing Day Monday, Christmas observed Tuesday.
        $h2022 = KenyaHolidays::forYear(2022);
        $this->assertSame('Boxing Day', $h2022['2022-12-26']);
        $this->assertSame('Christmas Day (observed)', $h2022['2022-12-27']);

        // 2026: Mashujaa Day 20 Oct is a Tuesday; Mazingira Day 10 Oct is a Saturday (not moved).
        $this->assertArrayNotHasKey('2026-10-12', $h2026);
        // 2027: Labour Day Saturday, Madaraka Day Tuesday; New Year 2023 was a Sunday -> Monday 2 Jan.
        $this->assertSame("New Year's Day (observed)", KenyaHolidays::forYear(2023)['2023-01-02']);
    }

    public function test_leave_days_exclude_weekends_and_public_holidays(): void
    {
        $this->enterTenant();
        $service = app(LeaveService::class);

        // Thu 2 Apr 2026 to Tue 7 Apr 2026: Good Friday (3rd), weekend, Easter Monday (6th) excluded.
        $this->assertSame(2.0, $service->countDays($this->annual(), '2026-04-02', '2026-04-07'));
        // Mashujaa Day Tue 20 Oct 2026: Mon 19 - Fri 23 = 4 working days.
        $this->assertSame(4.0, $service->countDays($this->annual(), '2026-10-19', '2026-10-23'));

        $maternity = LeaveType::query()->where('code', 'maternity')->firstOrFail();
        $this->assertSame(6.0, $service->countDays($maternity, '2026-04-02', '2026-04-07')); // calendar days

        // A request covering only Good Friday to Easter Monday uses no working days.
        $employee = app(EmployeeService::class)->create(['first_name' => 'A', 'last_name' => 'B', 'hire_date' => '2025-01-01']);
        $this->expectException(HRException::class);
        $this->expectExceptionMessage('weekends or public holidays');
        $service->request($employee, $this->annual(), '2026-04-03', '2026-04-06');
    }

    public function test_request_approve_and_balance_enforcement(): void
    {
        $this->enterTenant();
        $this->travelTo('2026-06-10');
        $service = app(LeaveService::class);
        $employee = $this->employee();

        // Accrued to end of June: 6 x 1.75 = 10.5 days.
        $this->assertSame(10.5, $service->available($employee, $this->annual(), now()->endOfMonth()));

        $request = $service->request($employee, $this->annual(), '2026-06-15', '2026-06-19', 'Family visit');
        $this->assertSame(5.0, (float) $request->days);
        $balance = $service->balance($employee, $this->annual(), 2026);
        $this->assertSame(21.0, (float) $balance->entitled);
        $this->assertSame(5.0, (float) $balance->pending);

        // Overlap is rejected.
        try {
            $service->request($employee, $this->annual(), '2026-06-18', '2026-06-22');
            $this->fail('Overlap accepted');
        } catch (HRException $e) {
            $this->assertStringContainsString('overlap', $e->getMessage());
        }

        // More than accrued (5.5 left in June) is rejected.
        try {
            $service->request($employee, $this->annual(), '2026-06-22', '2026-06-30');
            $this->fail('Over-balance accepted');
        } catch (HRException $e) {
            $this->assertStringContainsString('Insufficient', $e->getMessage());
        }

        $service->approve($request);
        $balance->refresh();
        $this->assertSame(LeaveRequest::STATUS_APPROVED, $request->fresh()->status);
        $this->assertSame(0.0, (float) $balance->pending);
        $this->assertSame(5.0, (float) $balance->taken);

        // Cancel approved leave returns the days.
        $service->cancel($request->fresh(), 'Trip postponed');
        $this->assertSame(0.0, (float) $balance->fresh()->taken);

        // Reject a pending one.
        $second = $service->request($employee, $this->annual(), '2026-06-22', '2026-06-24');
        $service->reject($second, 'Stock take week');
        $this->assertSame(0.0, (float) $balance->fresh()->pending);
        $this->assertSame(LeaveRequest::STATUS_REJECTED, $second->fresh()->status);
    }

    public function test_gender_restricted_leave_is_rejected(): void
    {
        $this->enterTenant();
        $service = app(LeaveService::class);
        $employee = $this->employee();
        $paternity = LeaveType::query()->where('code', 'paternity')->firstOrFail();

        $this->expectException(HRException::class);
        $service->request($employee, $paternity, '2026-06-01', '2026-06-05');
    }

    public function test_pro_rata_entitlement_and_capped_carry_forward(): void
    {
        $this->enterTenant();
        $service = app(LeaveService::class);
        // Joined 10 July 2025: July..December = 6 months -> 10.5 days.
        $employee = $this->employee(['hire_date' => '2025-07-10']);
        $balance = $service->balance($employee, $this->annual(), 2025);
        $this->assertSame(10.5, (float) $balance->entitled);

        $balance->forceFill(['taken' => 3])->save();
        $service->carryForward(2025);
        $this->assertSame(5.0, (float) $service->balance($employee, $this->annual(), 2026)->carried_forward); // 7.5 capped at 5

        app(Settings::class)->set('hr.leave_carry_forward_max', 10);
        $service->carryForward(2025);
        $this->assertSame(7.5, (float) $service->balance($employee, $this->annual(), 2026)->carried_forward);
    }
}
