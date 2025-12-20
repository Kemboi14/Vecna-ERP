<?php

namespace Modules\HR\Services;

use Modules\HR\Models\Employee;
use Modules\HR\Models\LeaveRequest;
use Modules\HR\Models\LeaveType;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class LeaveService
{
    public function requestLeave(array $data): LeaveRequest
    {
        $employee = Employee::findOrFail($data['employee_id']);
        $leaveType = LeaveType::findOrFail($data['leave_type_id']);

        // Validate leave balance
        $validation = $this->validateLeaveRequest($employee, $leaveType, $data);
        if (!$validation['is_valid']) {
            throw new \InvalidArgumentException(implode(', ', $validation['errors']));
        }

        $daysRequested = $this->calculateLeaveDays($data['start_date'], $data['end_date']);

        return LeaveRequest::create([
            'employee_id' => $data['employee_id'],
            'leave_type_id' => $data['leave_type_id'],
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'days_requested' => $daysRequested,
            'reason' => $data['reason'] ?? null,
            'status' => 'pending',
            'created_by' => auth()->id(),
            'tenant_id' => tenant()?->id,
        ]);
    }

    public function approveLeaveRequest(int $leaveRequestId, array $data): LeaveRequest
    {
        $leaveRequest = LeaveRequest::findOrFail($leaveRequestId);

        if ($leaveRequest->status !== 'pending') {
            throw new \InvalidArgumentException('Leave request is not pending');
        }

        $leaveRequest->update([
            'status' => 'approved',
            'approved_by' => auth()->id(),
            'approved_at' => now(),
        ]);

        return $leaveRequest;
    }

    public function rejectLeaveRequest(int $leaveRequestId, string $rejectionReason): LeaveRequest
    {
        $leaveRequest = LeaveRequest::findOrFail($leaveRequestId);

        if ($leaveRequest->status !== 'pending') {
            throw new \InvalidArgumentException('Leave request is not pending');
        }

        $leaveRequest->update([
            'status' => 'rejected',
            'rejection_reason' => $rejectionReason,
        ]);

        return $leaveRequest;
    }

    public function cancelLeaveRequest(int $leaveRequestId): LeaveRequest
    {
        $leaveRequest = LeaveRequest::findOrFail($leaveRequestId);

        if (!in_array($leaveRequest->status, ['pending', 'approved'])) {
            throw new \InvalidArgumentException('Leave request cannot be cancelled');
        }

        $leaveRequest->update([
            'status' => 'cancelled',
        ]);

        return $leaveRequest;
    }

    public function getEmployeeLeaveBalance(Employee $employee, Carbon $asOf = null): array
    {
        $asOf = $asOf ?? now();
        $yearStart = $asOf->copy()->startOfYear();
        $yearEnd = $asOf->copy()->endOfYear();

        $leaveTypes = LeaveType::active()->get();
        $balances = [];

        foreach ($leaveTypes as $leaveType) {
            $totalAllowed = $leaveType->days_allowed_per_year;
            $taken = $this->getLeaveTaken($employee, $leaveType, $yearStart, $yearEnd);
            $pending = $this->getPendingLeave($employee, $leaveType, $yearStart, $yearEnd);

            $balances[$leaveType->code] = [
                'leave_type' => $leaveType,
                'total_allowed' => $totalAllowed,
                'taken' => $taken,
                'pending' => $pending,
                'available' => $totalAllowed - $taken - $pending,
            ];
        }

        return $balances;
    }

    public function getLeaveReport(Carbon $startDate, Carbon $endDate, ?int $departmentId = null): array
    {
        $query = LeaveRequest::with(['employee', 'leaveType', 'approvedBy'])
            ->whereBetween('start_date', [$startDate, $endDate]);

        if ($departmentId) {
            $query->whereHas('employee', function ($q) use ($departmentId) {
                $q->where('department_id', $departmentId);
            });
        }

        $leaveRequests = $query->get();

        $summary = [
            'total_requests' => $leaveRequests->count(),
            'pending_requests' => $leaveRequests->where('status', 'pending')->count(),
            'approved_requests' => $leaveRequests->where('status', 'approved')->count(),
            'rejected_requests' => $leaveRequests->where('status', 'rejected')->count(),
            'cancelled_requests' => $leaveRequests->where('status', 'cancelled')->count(),
            'total_days_taken' => $leaveRequests->where('status', 'approved')->sum('days_requested'),
        ];

        $byLeaveType = $leaveRequests->groupBy('leave_type.name')
            ->map(function ($requests, $type) {
                return [
                    'leave_type' => $type,
                    'total_requests' => $requests->count(),
                    'approved_requests' => $requests->where('status', 'approved')->count(),
                    'total_days' => $requests->where('status', 'approved')->sum('days_requested'),
                ];
            })
            ->values();

        $byDepartment = $leaveRequests->groupBy('employee.department.name')
            ->map(function ($requests, $department) {
                return [
                    'department' => $department,
                    'total_requests' => $requests->count(),
                    'approved_requests' => $requests->where('status', 'approved')->count(),
                    'total_days' => $requests->where('status', 'approved')->sum('days_requested'),
                ];
            })
            ->values();

        return [
            'period' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
            ],
            'summary' => $summary,
            'by_leave_type' => $byLeaveType,
            'by_department' => $byDepartment,
            'requests' => $leaveRequests,
        ];
    }

    private function validateLeaveRequest(Employee $employee, LeaveType $leaveType, array $data): array
    {
        $errors = [];

        // Check if employee has sufficient leave balance
        $balance = $this->getEmployeeLeaveBalance($employee);
        $leaveTypeBalance = isset($balance[$leaveType->code]) ? $balance[$leaveType->code]['available'] : $leaveType->days_allowed_per_year;

        $daysRequested = $this->calculateLeaveDays($data['start_date'], $data['end_date']);

        if ($daysRequested > $leaveTypeBalance) {
            $errors[] = "Insufficient {$leaveType->name} balance. Available: {$leaveTypeBalance}, Requested: {$daysRequested}";
        }

        // Check for overlapping leave requests
        $overlappingRequests = $this->checkOverlappingLeave($employee, $data['start_date'], $data['end_date']);
        if ($overlappingRequests > 0) {
            $errors[] = 'Leave dates overlap with existing leave requests';
        }

        // Check minimum notice period (simplified - 3 days for annual leave)
        if ($leaveType->requires_approval) {
            $noticePeriod = now()->diffInDays(Carbon::parse($data['start_date']));
            if ($noticePeriod < 3) {
                $errors[] = 'Minimum 3 days notice required for this leave type';
            }
        }

        return [
            'is_valid' => empty($errors),
            'errors' => $errors,
        ];
    }

    private function calculateLeaveDays(string $startDate, string $endDate): int
    {
        $start = Carbon::parse($startDate);
        $end = Carbon::parse($endDate);
        
        // Add 1 to include both start and end dates
        return $start->diffInDays($end) + 1;
    }

    private function getLeaveTaken(Employee $employee, LeaveType $leaveType, Carbon $yearStart, Carbon $yearEnd): int
    {
        return LeaveRequest::where('employee_id', $employee->id)
            ->where('leave_type_id', $leaveType->id)
            ->where('status', 'approved')
            ->whereBetween('start_date', [$yearStart, $yearEnd])
            ->sum('days_requested');
    }

    private function getPendingLeave(Employee $employee, LeaveType $leaveType, Carbon $yearStart, Carbon $yearEnd): int
    {
        return LeaveRequest::where('employee_id', $employee->id)
            ->where('leave_type_id', $leaveType->id)
            ->where('status', 'pending')
            ->whereBetween('start_date', [$yearStart, $yearEnd])
            ->sum('days_requested');
    }

    private function checkOverlappingLeave(Employee $employee, string $startDate, string $endDate): int
    {
        return LeaveRequest::where('employee_id', $employee->id)
            ->whereIn('status', ['pending', 'approved'])
            ->where(function ($query) use ($startDate, $endDate) {
                $query->where(function ($subQuery) use ($startDate, $endDate) {
                    $subQuery->where('start_date', '<=', $endDate)
                          ->where('end_date', '>=', $startDate);
                })->orWhere(function ($subQuery) use ($startDate, $endDate) {
                    $subQuery->where('start_date', '<=', $startDate)
                          ->where('end_date', '>=', $startDate);
                });
            })
            ->count();
    }

    public function getLeaveCalendar(Carbon $startDate, Carbon $endDate, ?int $departmentId = null): array
    {
        $query = LeaveRequest::with(['employee', 'leaveType'])
            ->where('status', 'approved')
            ->whereBetween('start_date', [$startDate, $endDate]);

        if ($departmentId) {
            $query->whereHas('employee', function ($q) use ($departmentId) {
                $q->where('department_id', $departmentId);
            });
        }

        $leaveRequests = $query->get();
        $calendar = [];

        foreach ($leaveRequests as $request) {
            $calendar[] = [
                'id' => $request->id,
                'title' => "{$request->employee->full_name} - {$request->leaveType->name}",
                'start' => $request->start_date,
                'end' => $request->end_date,
                'employee' => $request->employee,
                'leave_type' => $request->leaveType,
                'days' => $request->days_requested,
            ];
        }

        return [
            'period' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
            ],
            'calendar' => $calendar,
        ];
    }
}
