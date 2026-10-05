<?php

namespace Modules\HR\Models;

use App\Models\User;
use App\Traits\BranchAware;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Core\Services\DocumentNumber;
use Modules\HR\Exceptions\HRException;

class Employee extends Model
{
    use BranchAware;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_ON_LEAVE = 'on_leave';
    public const STATUS_SUSPENDED = 'suspended';
    public const STATUS_TERMINATED = 'terminated';

    public const STATUSES = [
        self::STATUS_ACTIVE => 'Active',
        self::STATUS_ON_LEAVE => 'On leave',
        self::STATUS_SUSPENDED => 'Suspended (unpaid)',
        self::STATUS_TERMINATED => 'Terminated',
    ];

    public const EMPLOYMENT_TYPES = [
        'permanent' => 'Permanent',
        'contract' => 'Fixed-term contract',
        'casual' => 'Casual',
        'intern' => 'Intern',
    ];

    public const PAYMENT_METHODS = [
        'bank' => 'Bank transfer',
        'mpesa' => 'M-Pesa',
        'cash' => 'Cash',
    ];

    public const GENDERS = ['female' => 'Female', 'male' => 'Male'];

    public const TERMINATION_REASONS = [
        'resignation' => 'Resignation',
        'contract_end' => 'End of contract',
        'redundancy' => 'Redundancy',
        'dismissal' => 'Summary dismissal',
        'termination' => 'Termination with notice',
        'retirement' => 'Retirement',
        'death' => 'Death',
        'other' => 'Other',
    ];

    protected $fillable = [
        'employee_number', 'first_name', 'middle_name', 'last_name', 'national_id', 'kra_pin',
        'nssf_number', 'shif_number', 'phone', 'email', 'date_of_birth', 'gender', 'address',
        'emergency_contact_name', 'emergency_contact_phone',
        'hire_date', 'termination_date', 'termination_reason', 'employment_type', 'status',
        'department_id', 'job_title_id', 'branch_id', 'manager_id', 'user_id',
        'basic_salary', 'pay_frequency', 'payment_method', 'bank_name', 'bank_branch', 'bank_code',
        'bank_account_number', 'bank_account_name', 'mpesa_phone',
        'is_resident', 'has_disability_exemption', 'disability_certificate_number',
        'helb_monthly_deduction', 'pension_contribution', 'insurance_premium', 'notes',
    ];

    protected $attributes = [
        'status' => self::STATUS_ACTIVE,
        'employment_type' => 'permanent',
        'pay_frequency' => 'monthly',
        'payment_method' => 'bank',
        'is_resident' => true,
        'has_disability_exemption' => false,
        'basic_salary' => 0,
        'helb_monthly_deduction' => 0,
        'pension_contribution' => 0,
        'insurance_premium' => 0,
    ];

    protected $casts = [
        'date_of_birth' => 'date',
        'hire_date' => 'date',
        'termination_date' => 'date',
        'basic_salary' => 'decimal:2',
        'helb_monthly_deduction' => 'decimal:2',
        'pension_contribution' => 'decimal:2',
        'insurance_premium' => 'decimal:2',
        'is_resident' => 'boolean',
        'has_disability_exemption' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (Employee $employee) {
            if (blank($employee->employee_number)) {
                $employee->employee_number = DocumentNumber::code('EMP');
            }

            $employee->created_by ??= auth()->id();
        });

        static::saving(function (Employee $employee) {
            $employee->kra_pin = $employee->kra_pin ? strtoupper(trim($employee->kra_pin)) : null;

            if ($employee->manager_id && $employee->exists && (int) $employee->manager_id === (int) $employee->id) {
                throw new HRException('An employee cannot be their own manager.');
            }
        });

        static::deleting(function (Employee $employee) {
            if ($employee->payslips()->exists()) {
                throw new HRException('This employee has payslips on record. Terminate the employee instead of deleting.');
            }
        });
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function jobTitle(): BelongsTo
    {
        return $this->belongsTo(JobTitle::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'manager_id');
    }

    public function subordinates(): HasMany
    {
        return $this->hasMany(self::class, 'manager_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function allowances(): HasMany
    {
        return $this->hasMany(EmployeeAllowance::class);
    }

    public function deductions(): HasMany
    {
        return $this->hasMany(EmployeeDeduction::class);
    }

    public function leaveBalances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_ACTIVE, self::STATUS_ON_LEAVE]);
    }

    /** Employees to be paid for a period: employed at some point in it and not suspended. */
    public function scopePayableBetween(Builder $query, CarbonInterface $start, CarbonInterface $end): Builder
    {
        return $query
            ->whereDate('hire_date', '<=', $end->toDateString())
            ->where(fn (Builder $q) => $q->whereNull('termination_date')->orWhereDate('termination_date', '>=', $start->toDateString()))
            ->where('status', '!=', self::STATUS_SUSPENDED);
    }

    public function getFullNameAttribute(): string
    {
        return trim(implode(' ', array_filter([$this->first_name, $this->middle_name, $this->last_name])));
    }

    public function getLabelAttribute(): string
    {
        return "{$this->full_name} ({$this->employee_number})";
    }

    public function isActive(): bool
    {
        return in_array($this->status, [self::STATUS_ACTIVE, self::STATUS_ON_LEAVE], true);
    }
}
