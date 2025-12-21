<?php

namespace Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollRecord extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'employee_id',
        'payroll_period_id',
        'basic_salary',
        'housing_allowance',
        'transport_allowance',
        'medical_allowance',
        'other_allowances',
        'gross_pay',
        'paye_tax',
        'shif_deduction',
        'nssf_deduction',
        'housing_levy',
        'helb_deduction',
        'other_deductions',
        'total_deductions',
        'net_pay',
        'status',
        'notes',
        'created_by',
        'tenant_id',
    ];

    protected $casts = [
        'basic_salary' => 'decimal:2',
        'housing_allowance' => 'decimal:2',
        'transport_allowance' => 'decimal:2',
        'medical_allowance' => 'decimal:2',
        'other_allowances' => 'decimal:2',
        'gross_pay' => 'decimal:2',
        'paye_tax' => 'decimal:2',
        'shif_deduction' => 'decimal:2',
        'nssf_deduction' => 'decimal:2',
        'housing_levy' => 'decimal:2',
        'helb_deduction' => 'decimal:2',
        'other_deductions' => 'decimal:2',
        'total_deductions' => 'decimal:2',
        'net_pay' => 'decimal:2',
    ];

    protected $hidden = [
        'created_by',
        'tenant_id',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function payrollPeriod(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class);
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    public function scopeProcessed($query)
    {
        return $query->where('status', 'processed');
    }

    public function scopePaid($query)
    {
        return $query->where('status', 'paid');
    }

    public function scopeByEmployee($query, $employeeId)
    {
        return $query->where('employee_id', $employeeId);
    }

    public function scopeByPeriod($query, $periodId)
    {
        return $query->where('payroll_period_id', $periodId);
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    public function isProcessed(): bool
    {
        return $this->status === 'processed';
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    public function calculateTotalAllowances(): float
    {
        return $this->housing_allowance + $this->transport_allowance + $this->medical_allowance + $this->other_allowances;
    }

    public function calculateTotalDeductions(): float
    {
        return $this->paye_tax + $this->nhif_deduction + $this->nssf_deduction + $this->helb_deduction + $this->other_deductions;
    }

    public function calculateGrossPay(): float
    {
        return $this->basic_salary + $this->calculateTotalAllowances();
    }

    public function calculateNetPay(): float
    {
        return $this->gross_pay - $this->calculateTotalDeductions();
    }
}
