<?php

namespace Modules\HR\Services;

use Modules\HR\Models\Employee;
use Modules\HR\Models\PayrollRecord;
use Modules\HR\Models\PayrollPeriod;
use Modules\HR\Models\SalaryComponent;
use Modules\HR\Models\AttendanceRecord;
use Carbon\Carbon;

class EnhancedPayrollService
{
    protected $attendanceService;

    public function __construct(AttendanceService $attendanceService)
    {
        $this->attendanceService = $attendanceService;
    }

    /**
     * Calculate complete payroll for employee
     */
    public function calculateEmployeePayroll(Employee $employee, Carbon $startDate, Carbon $endDate): array
    {
        // Get attendance data
        $attendanceSummary = $this->attendanceService->getEmployeeAttendanceSummary($employee, $startDate, $endDate);
        
        // Get salary components
        $earnings = $this->calculateEarnings($employee, $attendanceSummary);
        $deductions = $this->calculateDeductions($employee, $earnings['gross_salary']);
        
        $netSalary = $earnings['total_earnings'] - $deductions['total_deductions'];

        return [
            'employee_id' => $employee->id,
            'employee_name' => $employee->full_name,
            'period_start' => $startDate,
            'period_end' => $endDate,
            'attendance' => $attendanceSummary,
            'earnings' => $earnings,
            'deductions' => $deductions,
            'net_salary' => $netSalary,
        ];
    }

    /**
     * Calculate all earnings
     */
    protected function calculateEarnings(Employee $employee, array $attendanceSummary): array
    {
        // Get active earning components
        $components = SalaryComponent::where('employee_id', $employee->id)
            ->where('type', 'earning')
            ->where('is_active', true)
            ->get();

        $earnings = [];
        $grossSalary = 0;

        foreach ($components as $component) {
            if ($component->is_recurring) {
                // Prorate based on days worked if applicable
                if ($component->name === 'Basic Salary') {
                    $amount = $this->prorateSalary(
                        $component->amount,
                        $attendanceSummary['working_days'],
                        $attendanceSummary['present_days'] + $attendanceSummary['leave_days']
                    );
                } else {
                    $amount = $component->amount;
                }
            } else {
                $amount = $component->amount;
            }

            $earnings[$component->name] = $amount;
            $grossSalary += $amount;
        }

        // Calculate overtime if applicable
        $overtimePay = $this->calculateOvertimePay($employee, $attendanceSummary);
        if ($overtimePay > 0) {
            $earnings['Overtime Pay'] = $overtimePay;
        }

        return [
            'components' => $earnings,
            'gross_salary' => $grossSalary,
            'overtime_pay' => $overtimePay,
            'total_earnings' => $grossSalary + $overtimePay,
        ];
    }

    /**
     * Calculate all deductions including statutory
     */
    protected function calculateDeductions(Employee $employee, float $grossSalary): array
    {
        // Statutory deductions
        $payeTax = $this->calculatePAYE($grossSalary);
        $shif = $this->calculateSHIF($grossSalary);
        $nssf = $this->calculateNSSF($grossSalary);
        $housingLevy = $this->calculateHousingLevy($grossSalary);

        $deductions = [
            'PAYE Tax' => $payeTax,
            'SHIF' => $shif,
            'NSSF' => $nssf,
            'Housing Levy' => $housingLevy,
        ];

        $totalDeductions = $payeTax + $shif + $nssf + $housingLevy;

        // Get custom deduction components
        $customDeductions = SalaryComponent::where('employee_id', $employee->id)
            ->where('type', 'deduction')
            ->where('is_active', true)
            ->get();

        foreach ($customDeductions as $deduction) {
            $deductions[$deduction->name] = $deduction->amount;
            $totalDeductions += $deduction->amount;
        }

        return [
            'components' => $deductions,
            'paye_tax' => $payeTax,
            'shif' => $shif,
            'nssf' => $nssf,
            'housing_levy' => $housingLevy,
            'total_deductions' => $totalDeductions,
        ];
    }

    /**
     * Kenya PAYE Tax calculation
     */
    protected function calculatePAYE(float $grossSalary): float
    {
        // Kenya PAYE rates 2024 (monthly)
        $taxBands = [
            ['limit' => 24000, 'rate' => 0.10],      // Up to KES 24,000 - 10%
            ['limit' => 32333, 'rate' => 0.25],      // KES 24,001 - 32,333 - 25%
            ['limit' => 500000, 'rate' => 0.30],     // KES 32,334 - 500,000 - 30%
            ['limit' => 800000, 'rate' => 0.325],    // KES 500,001 - 800,000 - 32.5%
            ['limit' => PHP_FLOAT_MAX, 'rate' => 0.35], // Above KES 800,000 - 35%
        ];

        $tax = 0;
        $previousLimit = 0;

        foreach ($taxBands as $band) {
            if ($grossSalary > $previousLimit) {
                $taxableInBand = min($grossSalary, $band['limit']) - $previousLimit;
                $tax += $taxableInBand * $band['rate'];
                $previousLimit = $band['limit'];
            } else {
                break;
            }
        }

        // Personal relief (KES 2,400 monthly as of 2024)
        $personalRelief = 2400;
        $tax = max(0, $tax - $personalRelief);

        return round($tax, 2);
    }

    /**
     * Calculate Housing Levy (1.5% of gross salary) - Effective 2024
     */
    protected function calculateHousingLevy(float $grossSalary): float
    {
        return round($grossSalary * 0.015, 2);
    }

    /**
     * Kenya SHIF (Social Health Insurance Fund) calculation
     * Replaced NHIF in 2024 - using same tiered rates
     */
    protected function calculateSHIF(float $grossSalary): float
    {
        $nhifRates = [
            [0, 5999, 150],
            [6000, 7999, 300],
            [8000, 11999, 400],
            [12000, 14999, 500],
            [15000, 19999, 600],
            [20000, 24999, 750],
            [25000, 29999, 850],
            [30000, 34999, 900],
            [35000, 39999, 950],
            [40000, 44999, 1000],
            [45000, 49999, 1100],
            [50000, 59999, 1200],
            [60000, 69999, 1300],
            [70000, 79999, 1400],
            [80000, 89999, 1500],
            [90000, 99999, 1600],
            [100000, PHP_FLOAT_MAX, 1700],
        ];

        foreach ($nhifRates as $rate) {
            if ($grossSalary >= $rate[0] && $grossSalary <= $rate[1]) {
                return $rate[2];
            }
        }

        return 1700;
    }

    /**
     * Kenya NSSF calculation (New rates 2023)
     */
    protected function calculateNSSF(float $grossSalary): float
    {
        $tier1Limit = 7000;
        $tier2Limit = 36000;
        $rate = 0.06;

        $tier1 = min($grossSalary, $tier1Limit) * $rate;
        $tier2 = 0;

        if ($grossSalary > $tier1Limit) {
            $tier2 = min($grossSalary - $tier1Limit, $tier2Limit - $tier1Limit) * $rate;
        }

        return round($tier1 + $tier2, 2);
    }

    /**
     * Calculate overtime pay
     */
    protected function calculateOvertimePay(Employee $employee, array $attendanceSummary): float
    {
        $totalHours = $attendanceSummary['total_hours'] / 60; // Convert minutes to hours
        $standardHoursPerDay = 8;
        $workingDays = $attendanceSummary['present_days'];
        $standardHours = $workingDays * $standardHoursPerDay;

        $overtimeHours = max(0, $totalHours - $standardHours);

        if ($overtimeHours === 0) {
            return 0;
        }

        // Get basic salary component
        $basicSalary = SalaryComponent::where('employee_id', $employee->id)
            ->where('name', 'Basic Salary')
            ->where('type', 'earning')
            ->first();

        if (!$basicSalary) {
            return 0;
        }

        // Calculate hourly rate (assuming 22 working days per month, 8 hours per day)
        $hourlyRate = $basicSalary->amount / (22 * 8);
        
        // Overtime rate is 1.5x normal rate
        $overtimeRate = $hourlyRate * 1.5;

        return round($overtimeHours * $overtimeRate, 2);
    }

    /**
     * Prorate salary based on days worked
     */
    protected function prorateSalary(float $monthlySalary, int $totalWorkingDays, int $daysWorked): float
    {
        if ($totalWorkingDays === 0) {
            return 0;
        }

        return round(($monthlySalary / $totalWorkingDays) * $daysWorked, 2);
    }

    /**
     * Process payroll for period
     */
    public function processPayrollPeriod(PayrollPeriod $period): array
    {
        $employees = Employee::where('status', 'active')->get();
        $processed = [];

        foreach ($employees as $employee) {
            $payroll = $this->calculateEmployeePayroll(
                $employee,
                Carbon::parse($period->start_date),
                Carbon::parse($period->end_date)
            );

            // Create payroll record
            $record = PayrollRecord::create([
                'employee_id' => $employee->id,
                'payroll_period_id' => $period->id,
                'amount' => $payroll['net_salary'],
                'gross_salary' => $payroll['earnings']['gross_salary'],
                'total_earnings' => $payroll['earnings']['total_earnings'],
                'total_deductions' => $payroll['deductions']['total_deductions'],
                'paye_tax' => $payroll['deductions']['paye_tax'],
                'nhif' => $payroll['deductions']['nhif'],
                'nssf' => $payroll['deductions']['nssf'],
                'net_salary' => $payroll['net_salary'],
                'days_worked' => $payroll['attendance']['present_days'] + $payroll['attendance']['leave_days'],
                'days_absent' => $payroll['attendance']['absent_days'],
                'overtime_hours' => ($payroll['earnings']['overtime_pay'] > 0) ? $payroll['attendance']['total_hours'] / 60 : 0,
                'overtime_pay' => $payroll['earnings']['overtime_pay'],
                'status' => 'pending',
            ]);

            $processed[] = $record;
        }

        return $processed;
    }
}
