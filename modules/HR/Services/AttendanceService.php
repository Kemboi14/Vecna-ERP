<?php

namespace Modules\HR\Services;

use Modules\HR\Models\AttendanceRecord;
use Modules\HR\Models\Employee;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class AttendanceService
{
    /**
     * Mark employee check-in
     */
    public function checkIn(Employee $employee, ?Carbon $time = null): AttendanceRecord
    {
        $time = $time ?? now();
        $date = $time->toDateString();

        $attendance = AttendanceRecord::firstOrCreate(
            [
                'employee_id' => $employee->id,
                'date' => $date,
            ],
            [
                'check_in' => $time,
                'status' => $this->determineStatus($employee, $time),
            ]
        );

        return $attendance;
    }

    /**
     * Mark employee check-out
     */
    public function checkOut(Employee $employee, ?Carbon $time = null): AttendanceRecord
    {
        $time = $time ?? now();
        $date = $time->toDateString();

        $attendance = AttendanceRecord::where('employee_id', $employee->id)
            ->where('date', $date)
            ->firstOrFail();

        $hoursWorked = $attendance->check_in->diffInMinutes($time);

        $attendance->update([
            'check_out' => $time,
            'hours_worked' => $hoursWorked,
        ]);

        return $attendance;
    }

    /**
     * Mark employee as absent
     */
    public function markAbsent(Employee $employee, Carbon $date, ?string $notes = null): AttendanceRecord
    {
        return AttendanceRecord::create([
            'employee_id' => $employee->id,
            'date' => $date,
            'status' => 'absent',
            'notes' => $notes,
        ]);
    }

    /**
     * Mark employee on leave
     */
    public function markOnLeave(Employee $employee, Carbon $startDate, Carbon $endDate): void
    {
        $dates = collect();
        $current = $startDate->copy();

        while ($current->lte($endDate)) {
            $dates->push($current->copy());
            $current->addDay();
        }

        foreach ($dates as $date) {
            AttendanceRecord::updateOrCreate(
                [
                    'employee_id' => $employee->id,
                    'date' => $date,
                ],
                [
                    'status' => 'on_leave',
                ]
            );
        }
    }

    /**
     * Get attendance summary for employee
     */
    public function getEmployeeAttendanceSummary(Employee $employee, Carbon $startDate, Carbon $endDate): array
    {
        $records = AttendanceRecord::where('employee_id', $employee->id)
            ->whereBetween('date', [$startDate, $endDate])
            ->get();

        $totalDays = $startDate->diffInDays($endDate) + 1;
        $workingDays = $this->getWorkingDays($startDate, $endDate);

        return [
            'total_days' => $totalDays,
            'working_days' => $workingDays,
            'present_days' => $records->where('status', 'present')->count(),
            'absent_days' => $records->where('status', 'absent')->count(),
            'late_days' => $records->where('status', 'late')->count(),
            'half_days' => $records->where('status', 'half_day')->count(),
            'leave_days' => $records->where('status', 'on_leave')->count(),
            'total_hours' => $records->sum('hours_worked'),
            'average_hours_per_day' => $records->avg('hours_worked'),
        ];
    }

    /**
     * Get department attendance report
     */
    public function getDepartmentAttendanceReport(int $departmentId, Carbon $date): Collection
    {
        $employees = Employee::where('department_id', $departmentId)
            ->where('status', 'active')
            ->get();

        return $employees->map(function ($employee) use ($date) {
            $attendance = AttendanceRecord::where('employee_id', $employee->id)
                ->where('date', $date)
                ->first();

            return [
                'employee' => $employee,
                'attendance' => $attendance,
                'status' => $attendance?->status ?? 'not_marked',
                'check_in' => $attendance?->check_in,
                'check_out' => $attendance?->check_out,
                'hours_worked' => $attendance?->hours_worked,
            ];
        });
    }

    /**
     * Determine attendance status based on check-in time
     */
    protected function determineStatus(Employee $employee, Carbon $time): string
    {
        // Standard work start time (can be made configurable per employee/department)
        $workStartTime = Carbon::parse($time->toDateString() . ' 09:00:00');
        $lateThreshold = $workStartTime->copy()->addMinutes(15);

        if ($time->greaterThan($lateThreshold)) {
            return 'late';
        }

        return 'present';
    }

    /**
     * Calculate working days (excluding weekends)
     */
    protected function getWorkingDays(Carbon $startDate, Carbon $endDate): int
    {
        $workingDays = 0;
        $current = $startDate->copy();

        while ($current->lte($endDate)) {
            if (!$current->isWeekend()) {
                $workingDays++;
            }
            $current->addDay();
        }

        return $workingDays;
    }
}
