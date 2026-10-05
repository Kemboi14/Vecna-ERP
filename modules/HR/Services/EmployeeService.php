<?php

namespace Modules\HR\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Core\Support\Plan;
use Modules\Finance\Services\AuditService;
use Modules\HR\Exceptions\HRException;
use Modules\HR\Models\Employee;

/**
 * Hiring and termination. Enforces the subscription plan's max_employees limit.
 */
class EmployeeService
{
    public function __construct(protected AuditService $audit)
    {
    }

    /** Employees counted against the plan limit (everyone not terminated). */
    public function headcount(): int
    {
        return Employee::query()->withoutGlobalScopes()->where('status', '!=', Employee::STATUS_TERMINATED)->count();
    }

    public function assertWithinPlanLimit(): void
    {
        if (! Plan::withinLimit('max_employees', $this->headcount())) {
            $limit = Plan::limit('max_employees');

            throw new HRException($limit === 0
                ? 'Your subscription plan does not include payroll employees. Upgrade to add employees.'
                : "Your subscription plan allows {$limit} employees. Upgrade your plan or terminate former employees to add more.");
        }
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): Employee
    {
        return DB::transaction(function () use ($data) {
            $this->assertWithinPlanLimit();

            if (! empty($data['kra_pin']) && ! preg_match('/^[AP]\d{9}[A-Z]$/i', trim((string) $data['kra_pin']))) {
                throw new HRException('The KRA PIN should look like A123456789B.');
            }

            $employee = Employee::create($data);
            $this->audit->record($employee, 'created', "Employee {$employee->full_name} added");

            return $employee;
        });
    }

    public function terminate(Employee $employee, CarbonInterface|string $date, string $reason): Employee
    {
        $date = Carbon::parse($date)->startOfDay();

        if ($employee->status === Employee::STATUS_TERMINATED) {
            throw new HRException("{$employee->full_name} is already terminated.");
        }

        if ($employee->hire_date && $date->lt($employee->hire_date)) {
            throw new HRException('The termination date cannot be before the hire date.');
        }

        $employee->forceFill([
            'status' => Employee::STATUS_TERMINATED,
            'termination_date' => $date->toDateString(),
            'termination_reason' => $reason,
        ])->save();

        $this->audit->record($employee, 'terminated', "Terminated on {$date->format('d M Y')}: {$reason}");

        return $employee;
    }
}
