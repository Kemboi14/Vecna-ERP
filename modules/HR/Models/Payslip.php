<?php

namespace Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One employee's pay for a payroll run. Written by PayrollService only (forceFill). */
class Payslip extends Model
{
    public const MONEY_COLUMNS = [
        'basic_salary', 'taxable_allowances', 'non_taxable_allowances', 'gross_pay',
        'nssf_tier1_employee', 'nssf_tier2_employee', 'nssf_employee',
        'nssf_tier1_employer', 'nssf_tier2_employer', 'nssf_employer',
        'shif', 'ahl_employee', 'ahl_employer', 'pension_contribution', 'pension_deduction',
        'taxable_pay', 'paye_before_relief', 'personal_relief', 'insurance_relief', 'ahl_relief',
        'paye', 'helb', 'other_deductions', 'total_deductions', 'net_pay', 'nita', 'employer_cost',
    ];

    protected $fillable = [];

    protected $attributes = ['is_resident' => true, 'has_disability_exemption' => false, 'days_worked_ratio' => 1];

    protected $casts = [
        'breakdown' => 'array',
        'is_resident' => 'boolean',
        'has_disability_exemption' => 'boolean',
        'days_worked_ratio' => 'decimal:4',
        'basic_salary' => 'decimal:2', 'taxable_allowances' => 'decimal:2', 'non_taxable_allowances' => 'decimal:2',
        'gross_pay' => 'decimal:2', 'nssf_tier1_employee' => 'decimal:2', 'nssf_tier2_employee' => 'decimal:2',
        'nssf_employee' => 'decimal:2', 'nssf_tier1_employer' => 'decimal:2', 'nssf_tier2_employer' => 'decimal:2',
        'nssf_employer' => 'decimal:2', 'shif' => 'decimal:2', 'ahl_employee' => 'decimal:2', 'ahl_employer' => 'decimal:2',
        'pension_contribution' => 'decimal:2', 'pension_deduction' => 'decimal:2', 'taxable_pay' => 'decimal:2',
        'paye_before_relief' => 'decimal:2', 'personal_relief' => 'decimal:2', 'insurance_relief' => 'decimal:2',
        'ahl_relief' => 'decimal:2', 'paye' => 'decimal:2', 'helb' => 'decimal:2', 'other_deductions' => 'decimal:2',
        'total_deductions' => 'decimal:2', 'net_pay' => 'decimal:2', 'nita' => 'decimal:2', 'employer_cost' => 'decimal:2',
    ];

    public function payrollRun(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
