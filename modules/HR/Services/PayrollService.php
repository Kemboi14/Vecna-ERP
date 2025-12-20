<?php

namespace Modules\HR\Services;

use Modules\HR\Models\Employee;
use Modules\HR\Models\PayrollRecord;
use Modules\HR\Models\PayrollPeriod;
use Carbon\Carbon;

class PayrollService
{
    public function calculatePayroll(Employee $employee, Carbon $startDate, Carbon $endDate): array
    {
        $basicSalary = $employee->basic_salary;
        $allowances = $employee->calculateTotalAllowances();
        $grossPay = $basicSalary + $allowances;

        $deductions = $this->calculateDeductions($employee, $grossPay, $startDate, $endDate);
        $netPay = $grossPay - $deductions['total'];

        return [
            'employee' => $employee,
            'period' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
            ],
            'earnings' => [
                'basic_salary' => $basicSalary,
                'housing_allowance' => $employee->housing_allowance,
                'transport_allowance' => $employee->transport_allowance,
                'medical_allowance' => $employee->medical_allowance,
                'other_allowances' => $employee->other_allowances,
                'total_allowances' => $allowances,
                'gross_pay' => $grossPay,
            ],
            'deductions' => $deductions,
            'net_pay' => $netPay,
        ];
    }

    public function calculatePAYETax(float $grossPay, Carbon $payDate): float
    {
        // Kenya PAYE tax calculation (simplified)
        $monthlyTaxable = $grossPay;
        
        // Tax bands for Kenya (2024 rates)
        $taxBands = [
            ['min' => 0, 'max' => 24000, 'rate' => 0.10],
            ['min' => 24001, 'max' => 32333, 'rate' => 0.15],
            ['min' => 32334, 'max' => 500000, 'rate' => 0.20],
            ['min' => 500001, 'max' => 800000, 'rate' => 0.25],
            ['min' => 800001, 'max' => null, 'rate' => 0.30],
        ];

        $monthlyTax = 0;
        $remainingTaxable = $monthlyTaxable;

        foreach ($taxBands as $band) {
            if ($remainingTaxable <= 0) break;

            $taxableInBand = min($remainingTaxable, $band['max'] - $band['min'] + 1);
            $monthlyTax += $taxableInBand * $band['rate'];
            $remainingTaxable -= $taxableInBand;
        }

        // Add personal relief (KES 2,400 per month)
        $monthlyTax -= 2400;

        return max(0, $monthlyTax);
    }

    public function calculateNHIFDeduction(float $grossPay): float
    {
        // NHIF rates for Kenya (2024)
        $nhifBands = [
            ['min' => 0, 'max' => 5999, 'rate' => 150],
            ['min' => 6000, 'max' => 7999, 'rate' => 300],
            ['min' => 8000, 'max' => 11999, 'rate' => 400],
            ['min' => 12000, 'max' => 14999, 'rate' => 500],
            ['min' => 15000, 'max' => 19999, 'rate' => 600],
            ['min' => 20000, 'max' => 24999, 'rate' => 750],
            ['min' => 25000, 'max' => 29999, 'rate' => 850],
            ['min' => 30000, 'max' => 34999, 'rate' => 900],
            ['min' => 35000, 'max' => 39999, 'rate' => 950],
            ['min' => 40000, 'max' => 44999, 'rate' => 1000],
            ['min' => 45000, 'max' => 49999, 'rate' => 1100],
            ['min' => 50000, 'max' => 59999, 'rate' => 1200],
            ['min' => 60000, 'max' => 69999, 'rate' => 1300],
            ['min' => 70000, 'max' => 79999, 'rate' => 1400],
            ['min' => 80000, 'max' => 89999, 'rate' => 1500],
            ['min' => 90000, 'max' => 99999, 'rate' => 1600],
            ['min' => 100000, 'max' => null, 'rate' => 1700],
        ];

        foreach ($nhifBands as $band) {
            if ($grossPay >= $band['min'] && ($band['max'] === null || $grossPay <= $band['max'])) {
                return $band['rate'];
            }
        }

        return 1700; // Maximum NHIF
    }

    public function calculateNSSFDeduction(float $grossPay): float
    {
        // NSSF rates for Kenya (Tier I - 6% of gross pay, capped at KES 2,400)
        $nssfRate = 0.06;
        $maxNSSF = 2400;
        
        return min($grossPay * $nssfRate, $maxNSSF);
    }

    public function calculateHELBDeduction(float $grossPay): float
    {
        // Higher Education Loans Board deduction (simplified - percentage based)
        $helbRate = 0.015; // 1.5% of gross pay
        $maxHELB = 2500; // Maximum HELB deduction
        
        return min($grossPay * $helbRate, $maxHELB);
    }

    public function calculateDeductions(Employee $employee, float $grossPay, Carbon $startDate, Carbon $endDate): array
    {
        $payeTax = $this->calculatePAYETax($grossPay, $endDate);
        $nhifDeduction = $this->calculateNHIFDeduction($grossPay);
        $nssfDeduction = $this->calculateNSSFDeduction($grossPay);
        $helbDeduction = $this->calculateHELBDeduction($grossPay);

        $totalDeductions = $payeTax + $nhifDeduction + $nssfDeduction + $helbDeduction;

        return [
            'paye_tax' => $payeTax,
            'nhif_deduction' => $nhifDeduction,
            'nssf_deduction' => $nssfDeduction,
            'helb_deduction' => $helbDeduction,
            'other_deductions' => 0,
            'total_deductions' => $totalDeductions,
            'total' => $totalDeductions, // Backward compatibility
        ];
    }

    public function processPayrollPeriod(PayrollPeriod $period): array
    {
        $employees = Employee::active()->get();
        $payrollRecords = [];
        $totalGrossPay = 0;
        $totalNetPay = 0;
        $totalDeductions = 0;

        foreach ($employees as $employee) {
            $payrollCalculation = $this->calculatePayroll($employee, $period->start_date, $period->end_date);
            
            $payrollRecord = PayrollRecord::create([
                'employee_id' => $employee->id,
                'payroll_period_id' => $period->id,
                'basic_salary' => $payrollCalculation['earnings']['basic_salary'],
                'housing_allowance' => $payrollCalculation['earnings']['housing_allowance'],
                'transport_allowance' => $payrollCalculation['earnings']['transport_allowance'],
                'medical_allowance' => $payrollCalculation['earnings']['medical_allowance'],
                'other_allowances' => $payrollCalculation['earnings']['other_allowances'],
                'gross_pay' => $payrollCalculation['earnings']['gross_pay'],
                'paye_tax' => $payrollCalculation['deductions']['paye_tax'],
                'nhif_deduction' => $payrollCalculation['deductions']['nhif_deduction'],
                'nssf_deduction' => $payrollCalculation['deductions']['nssf_deduction'],
                'helb_deduction' => $payrollCalculation['deductions']['helb_deduction'],
                'other_deductions' => $payrollCalculation['deductions']['other_deductions'],
                'total_deductions' => $payrollCalculation['deductions']['total_deductions'],
                'net_pay' => $payrollCalculation['net_pay'],
                'status' => 'approved',
                'created_by' => auth()->id(),
                'tenant_id' => tenant()?->id,
            ]);

            $payrollRecords[] = $payrollRecord;
            $totalGrossPay += $payrollCalculation['earnings']['gross_pay'];
            $totalNetPay += $payrollCalculation['net_pay'];
            $totalDeductions += $payrollCalculation['deductions']['total_deductions'];
        }

        // Update payroll period totals
        $period->update([
            'total_gross_pay' => $totalGrossPay,
            'total_net_pay' => $totalNetPay,
            'total_deductions' => $totalDeductions,
            'status' => 'completed',
        ]);

        return [
            'period' => $period,
            'employees_processed' => count($employees),
            'total_gross_pay' => $totalGrossPay,
            'total_net_pay' => $totalNetPay,
            'total_deductions' => $totalDeductions,
            'payroll_records' => $payrollRecords,
        ];
    }

    public function generatePayrollReport(PayrollPeriod $period): array
    {
        $payrollRecords = PayrollRecord::where('payroll_period_id', $period->id)
            ->with('employee.department', 'employee.role')
            ->get();

        $summary = [
            'total_employees' => $payrollRecords->count(),
            'total_gross_pay' => $payrollRecords->sum('gross_pay'),
            'total_net_pay' => $payrollRecords->sum('net_pay'),
            'total_deductions' => $payrollRecords->sum('total_deductions'),
            'total_paye_tax' => $payrollRecords->sum('paye_tax'),
            'total_nhif' => $payrollRecords->sum('nhif_deduction'),
            'total_nssf' => $payrollRecords->sum('nssf_deduction'),
            'total_helb' => $payrollRecords->sum('helb_deduction'),
        ];

        $departmentBreakdown = $payrollRecords->groupBy('employee.department.name')
            ->map(function ($records, $department) {
                return [
                    'department' => $department,
                    'employees' => $records->count(),
                    'total_gross' => $records->sum('gross_pay'),
                    'total_net' => $records->sum('net_pay'),
                ];
            })
            ->values();

        return [
            'period' => $period,
            'summary' => $summary,
            'department_breakdown' => $departmentBreakdown,
            'employees' => $payrollRecords,
            'generated_at' => now()->toISOString(),
        ];
    }

    public function calculateMonthlyTaxLiability(Carbon $month): array
    {
        $startDate = $month->copy()->startOfMonth();
        $endDate = $month->copy()->endOfMonth();

        $payrollRecords = PayrollRecord::whereBetween('created_at', [$startDate, $endDate])
            ->get();

        $totalPAYE = $payrollRecords->sum('paye_tax');
        $totalNHIF = $payrollRecords->sum('nhif_deduction');
        $totalNSSF = $payrollRecords->sum('nssf_deduction');

        return [
            'month' => $month->format('F Y'),
            'paye_tax' => $totalPAYE,
            'nhif_deduction' => $totalNHIF,
            'nssf_deduction' => $totalNSSF,
            'total_tax_liability' => $totalPAYE + $totalNHIF + $totalNSSF,
        ];
    }

    public function validatePayrollData(array $data): array
    {
        $errors = [];

        if (empty($data['employee_id'])) {
            $errors[] = 'Employee is required';
        }

        // Accept either payroll_period_id or period_start/period_end
        if (empty($data['payroll_period_id']) && (empty($data['period_start']) || empty($data['period_end']))) {
            $errors[] = 'Payroll period is required';
        }

        if (!empty($data['basic_salary']) && $data['basic_salary'] <= 0) {
            $errors[] = 'Basic salary must be greater than 0';
        }

        if (!empty($data['gross_pay']) && $data['gross_pay'] <= 0) {
            $errors[] = 'Gross pay must be greater than 0';
        }

        if (!empty($data['net_pay']) && $data['net_pay'] < 0) {
            $errors[] = 'Net pay cannot be negative';
        }

        return [
            'is_valid' => empty($errors),
            'errors' => $errors,
        ];
    }
}
