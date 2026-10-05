<?php

namespace Modules\HR\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Finance\Models\Account;
use Modules\Finance\Models\JournalEntry;
use Modules\HR\Exceptions\HRException;

/**
 * A monthly payroll. draft -> approved (salary journal posted) -> paid (net pay journal posted).
 * Any non-draft state can be voided (all journals reversed). Transitions live in PayrollService.
 */
class PayrollRun extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_PAID = 'paid';
    public const STATUS_VOID = 'void';

    public const STATUSES = [
        self::STATUS_DRAFT => 'Draft',
        self::STATUS_APPROVED => 'Approved',
        self::STATUS_PAID => 'Paid',
        self::STATUS_VOID => 'Void',
    ];

    public const TOTAL_COLUMNS = [
        'total_basic' => 'basic_salary',
        'total_gross' => 'gross_pay',
        'total_paye' => 'paye',
        'total_nssf_employee' => 'nssf_employee',
        'total_nssf_employer' => 'nssf_employer',
        'total_shif' => 'shif',
        'total_ahl_employee' => 'ahl_employee',
        'total_ahl_employer' => 'ahl_employer',
        'total_nita' => 'nita',
        'total_helb' => 'helb',
        'total_pension' => 'pension_contribution',
        'total_other_deductions' => 'other_deductions',
        'total_net' => 'net_pay',
        'total_employer_cost' => 'employer_cost',
    ];

    protected $fillable = ['period', 'pay_date', 'notes'];

    protected $attributes = [
        'status' => self::STATUS_DRAFT,
        'employee_count' => 0,
        'total_basic' => 0, 'total_gross' => 0, 'total_paye' => 0, 'total_nssf_employee' => 0,
        'total_nssf_employer' => 0, 'total_shif' => 0, 'total_ahl_employee' => 0, 'total_ahl_employer' => 0,
        'total_nita' => 0, 'total_helb' => 0, 'total_pension' => 0, 'total_other_deductions' => 0,
        'total_net' => 0, 'total_employer_cost' => 0,
    ];

    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
        'pay_date' => 'date',
        'employee_count' => 'integer',
        'approved_at' => 'datetime',
        'paid_at' => 'datetime',
        'voided_at' => 'datetime',
        'total_basic' => 'decimal:2', 'total_gross' => 'decimal:2', 'total_paye' => 'decimal:2',
        'total_nssf_employee' => 'decimal:2', 'total_nssf_employer' => 'decimal:2', 'total_shif' => 'decimal:2',
        'total_ahl_employee' => 'decimal:2', 'total_ahl_employer' => 'decimal:2', 'total_nita' => 'decimal:2',
        'total_helb' => 'decimal:2', 'total_pension' => 'decimal:2', 'total_other_deductions' => 'decimal:2',
        'total_net' => 'decimal:2', 'total_employer_cost' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::deleting(function (PayrollRun $run) {
            if ($run->status !== self::STATUS_DRAFT) {
                throw new HRException("Payroll {$run->number} has been approved. Void it instead of deleting.");
            }
        });
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function paymentJournalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'payment_journal_entry_id');
    }

    public function paymentAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'payment_account_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function getPeriodLabelAttribute(): string
    {
        return $this->period_start ? $this->period_start->format('F Y') : (string) $this->period;
    }
}
