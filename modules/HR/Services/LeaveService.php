<?php

namespace Modules\HR\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Core\Services\Settings;
use Modules\Finance\Services\AuditService;
use Modules\HR\Exceptions\HRException;
use Modules\HR\Models\Employee;
use Modules\HR\Models\LeaveBalance;
use Modules\HR\Models\LeaveRequest;
use Modules\HR\Models\LeaveType;
use Modules\HR\Support\KenyaHolidays;

/**
 * Leave entitlements, requests and balances.
 *
 * Entitlement rules:
 *  - Accruing types (annual leave) earn `monthly_accrual` days (1.75) for every month of
 *    service in the year. A month counts when the employee was in service on its 15th.
 *    Requests are checked against what has accrued up to the end of the month in which
 *    the leave ends, unless setting `hr.leave_allow_advance` is true (then the full-year
 *    pro-rata entitlement may be used).
 *  - Other types get `days_per_year` each year (0 when restricted to the other gender).
 *  - Unused carry-forward-able leave moves to the next year capped by
 *    setting `hr.leave_carry_forward_max` (default 5 days).
 */
class LeaveService
{
    public function __construct(protected Settings $settings, protected AuditService $audit)
    {
    }

    /** Days a leave of this type consumes between two dates (inclusive). */
    public function countDays(LeaveType $type, CarbonInterface|string $start, CarbonInterface|string $end): float
    {
        $start = CarbonImmutable::parse($start)->startOfDay();
        $end = CarbonImmutable::parse($end)->startOfDay();

        if ($end->lt($start)) {
            return 0.0;
        }

        return $type->countsWorkingDays()
            ? (float) KenyaHolidays::workingDaysBetween($start, $end)
            : (float) ($start->diffInDays($end) + 1);
    }

    /** Months of service in a year up to and including $throughMonth (1-12). */
    public function serviceMonths(Employee $employee, int $year, int $throughMonth = 12): int
    {
        $months = 0;

        for ($month = 1; $month <= $throughMonth; $month++) {
            $mid = CarbonImmutable::create($year, $month, 15)->startOfDay();
            $hired = $employee->hire_date && $employee->hire_date->lte($mid);
            $notLeft = ! $employee->termination_date || $employee->termination_date->gte($mid);
            $months += ($hired && $notLeft) ? 1 : 0;
        }

        return $months;
    }

    /** Full-year (pro-rata for joiners/leavers) entitlement for the year. */
    public function entitlementFor(Employee $employee, LeaveType $type, int $year): float
    {
        if ($type->gender && $employee->gender && $type->gender !== $employee->gender) {
            return 0.0;
        }

        if ($type->accrues_monthly) {
            return min((float) $type->days_per_year, round($this->serviceMonths($employee, $year) * $this->monthlyAccrual($type), 2));
        }

        return (float) $type->days_per_year;
    }

    /** Entitlement earned so far for accruing types, as of a date. */
    public function accruedTo(Employee $employee, LeaveType $type, CarbonInterface $asOf): float
    {
        if (! $type->accrues_monthly) {
            return $this->entitlementFor($employee, $type, $asOf->year);
        }

        return min(
            $this->entitlementFor($employee, $type, $asOf->year),
            round($this->serviceMonths($employee, $asOf->year, $asOf->month) * $this->monthlyAccrual($type), 2),
        );
    }

    /** The (refreshed) balance row for an employee, type and year. */
    public function balance(Employee $employee, LeaveType $type, int $year, bool $lock = false): LeaveBalance
    {
        $query = LeaveBalance::query()
            ->where('employee_id', $employee->id)
            ->where('leave_type_id', $type->id)
            ->where('year', $year);

        $balance = ($lock ? $query->lockForUpdate() : $query)->first()
            ?? LeaveBalance::create(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'year' => $year]);

        $entitled = $this->entitlementFor($employee, $type, $year);

        if ((float) $balance->entitled !== $entitled) {
            $balance->forceFill(['entitled' => $entitled])->save();
        }

        return $balance;
    }

    /** Create balance rows for every active leave type for the year. */
    public function initialiseBalances(Employee $employee, int $year): void
    {
        foreach (LeaveType::query()->active()->get() as $type) {
            $this->balance($employee, $type, $year);
        }
    }

    /** Days the employee may still request for this type, considering accrual to $asOf. */
    public function available(Employee $employee, LeaveType $type, CarbonInterface $asOf): float
    {
        $balance = $this->balance($employee, $type, $asOf->year);
        $earned = $type->accrues_monthly && ! $this->settings->get('hr.leave_allow_advance', false)
            ? $this->accruedTo($employee, $type, $asOf)
            : (float) $balance->entitled;

        return round($earned + (float) $balance->carried_forward - (float) $balance->taken - (float) $balance->pending, 2);
    }

    public function request(
        Employee $employee,
        LeaveType $type,
        CarbonInterface|string $start,
        CarbonInterface|string $end,
        ?string $reason = null,
    ): LeaveRequest {
        $start = Carbon::parse($start)->startOfDay();
        $end = Carbon::parse($end)->startOfDay();

        if (! $employee->isActive()) {
            throw new HRException("{$employee->full_name} is not an active employee.");
        }

        if (! $type->is_active) {
            throw new HRException("{$type->name} is no longer offered.");
        }

        if ($type->gender && $employee->gender !== $type->gender) {
            throw new HRException("{$type->name} applies to " . ($type->gender === 'female' ? 'female' : 'male') . ' employees only.');
        }

        if ($end->lt($start)) {
            throw new HRException('The leave end date is before the start date.');
        }

        if ($start->year !== $end->year) {
            throw new HRException('Leave cannot span two calendar years. Submit one request up to 31 December and another from 1 January.');
        }

        if ($employee->hire_date && $start->lt($employee->hire_date)) {
            throw new HRException('Leave cannot start before the employee\'s hire date.');
        }

        $days = $this->countDays($type, $start, $end);

        if ($days <= 0) {
            throw new HRException('The selected dates fall on weekends or public holidays only; no leave days would be used.');
        }

        return DB::transaction(function () use ($employee, $type, $start, $end, $reason, $days) {
            $overlap = LeaveRequest::query()
                ->where('employee_id', $employee->id)
                ->live()
                ->whereDate('start_date', '<=', $end->toDateString())
                ->whereDate('end_date', '>=', $start->toDateString())
                ->first();

            if ($overlap) {
                throw new HRException(sprintf(
                    'These dates overlap another %s leave request (%s to %s).',
                    $overlap->status, $overlap->start_date->format('d M Y'), $overlap->end_date->format('d M Y'),
                ));
            }

            $balance = $this->balance($employee, $type, $start->year, lock: true);
            $available = $this->available($employee, $type, $end);

            if ($days > $available) {
                throw new HRException(sprintf(
                    'Insufficient %s balance: %s day(s) requested, %s available%s.',
                    $type->name, self::fmt($days), self::fmt(max(0, $available)),
                    $type->accrues_monthly ? ' (accrued to ' . $end->format('M Y') . ')' : '',
                ));
            }

            $request = new LeaveRequest([
                'employee_id' => $employee->id,
                'leave_type_id' => $type->id,
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'reason' => $reason,
            ]);
            $request->forceFill(['days' => $days, 'status' => LeaveRequest::STATUS_PENDING, 'requested_by' => auth()->id()])->save();

            $balance->forceFill(['pending' => round((float) $balance->pending + $days, 2)])->save();

            return $request;
        });
    }

    public function approve(LeaveRequest $request, ?User $approver = null): LeaveRequest
    {
        $approver ??= auth()->user();

        return DB::transaction(function () use ($request, $approver) {
            $request = LeaveRequest::query()->lockForUpdate()->findOrFail($request->id);

            if (! $request->isPending()) {
                throw new HRException("Only pending requests can be approved; this one is {$request->status}.");
            }

            if ($approver && $request->employee?->user_id && (int) $request->employee->user_id === (int) $approver->id) {
                throw new HRException('You cannot approve your own leave request.');
            }

            $balance = $this->balance($request->employee, $request->leaveType, $request->start_date->year, lock: true);
            $days = (float) $request->days;
            $balance->forceFill([
                'pending' => max(0, round((float) $balance->pending - $days, 2)),
                'taken' => round((float) $balance->taken + $days, 2),
            ])->save();

            $request->forceFill([
                'status' => LeaveRequest::STATUS_APPROVED,
                'approved_by' => $approver?->id,
                'approved_at' => now(),
            ])->save();

            $this->audit->record($request, 'approved', "Approved {$request->leaveType->name} for {$request->employee->full_name} ({$days} days)");

            return $request;
        });
    }

    public function reject(LeaveRequest $request, string $reason): LeaveRequest
    {
        if (trim($reason) === '') {
            throw new HRException('Give a reason for rejecting the request.');
        }

        return DB::transaction(function () use ($request, $reason) {
            $request = LeaveRequest::query()->lockForUpdate()->findOrFail($request->id);

            if (! $request->isPending()) {
                throw new HRException("Only pending requests can be rejected; this one is {$request->status}.");
            }

            $balance = $this->balance($request->employee, $request->leaveType, $request->start_date->year, lock: true);
            $balance->forceFill(['pending' => max(0, round((float) $balance->pending - (float) $request->days, 2))])->save();

            $request->forceFill([
                'status' => LeaveRequest::STATUS_REJECTED,
                'approved_by' => auth()->id(),
                'approved_at' => now(),
                'rejection_reason' => mb_substr($reason, 0, 255),
            ])->save();

            $this->audit->record($request, 'rejected', "Rejected leave request: {$reason}");

            return $request;
        });
    }

    /** Withdraw a pending request, or cancel approved leave (days return to the balance). */
    public function cancel(LeaveRequest $request, ?string $reason = null): LeaveRequest
    {
        return DB::transaction(function () use ($request, $reason) {
            $request = LeaveRequest::query()->lockForUpdate()->findOrFail($request->id);

            if (! in_array($request->status, [LeaveRequest::STATUS_PENDING, LeaveRequest::STATUS_APPROVED], true)) {
                throw new HRException("This request is already {$request->status}.");
            }

            $balance = $this->balance($request->employee, $request->leaveType, $request->start_date->year, lock: true);
            $column = $request->isPending() ? 'pending' : 'taken';
            $balance->forceFill([$column => max(0, round((float) $balance->{$column} - (float) $request->days, 2))])->save();

            $request->forceFill([
                'status' => LeaveRequest::STATUS_CANCELLED,
                'cancelled_by' => auth()->id(),
                'cancelled_at' => now(),
                'rejection_reason' => $reason ? mb_substr($reason, 0, 255) : $request->rejection_reason,
            ])->save();

            $this->audit->record($request, 'cancelled', $reason ? "Cancelled: {$reason}" : 'Leave request cancelled');

            return $request;
        });
    }

    /**
     * Move unused leave from $fromYear into $fromYear + 1, capped by hr.leave_carry_forward_max.
     * Idempotent: the next year's carried_forward is set (not added). Returns rows updated.
     */
    public function carryForward(int $fromYear): int
    {
        $cap = (float) $this->settings->get('hr.leave_carry_forward_max', 5);
        $updated = 0;

        $balances = LeaveBalance::query()
            ->where('year', $fromYear)
            ->whereHas('leaveType', fn ($q) => $q->where('allow_carry_forward', true))
            ->with(['employee' => fn ($q) => $q->withoutGlobalScopes(), 'leaveType'])
            ->get();

        DB::transaction(function () use ($balances, $fromYear, $cap, &$updated) {
            foreach ($balances as $balance) {
                $employee = $balance->employee;

                if (! $employee || $employee->status === Employee::STATUS_TERMINATED) {
                    continue;
                }

                // Refresh the closing year's entitlement first (pro-rata may have changed).
                $closing = $this->balance($employee, $balance->leaveType, $fromYear);
                $unused = max(0, (float) $closing->entitled + (float) $closing->carried_forward - (float) $closing->taken - (float) $closing->pending);

                $next = $this->balance($employee, $balance->leaveType, $fromYear + 1, lock: true);
                $next->forceFill(['carried_forward' => round(min($unused, $cap), 2)])->save();
                $updated++;
            }
        });

        return $updated;
    }

    protected function monthlyAccrual(LeaveType $type): float
    {
        return (float) ($type->monthly_accrual ?: round((float) $type->days_per_year / 12, 4));
    }

    protected static function fmt(float $days): string
    {
        return rtrim(rtrim(number_format($days, 2), '0'), '.');
    }
}
