<?php

namespace Modules\Finance\Models;

use App\Models\User;
use App\Traits\BranchAware;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\CRM\Models\Supplier;
use Modules\Inventory\Models\Location;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Expense document. Use Modules\Finance\Services\ExpenseService for workflow transitions,
 * which keep the ledger, VAT register and audit trail consistent.
 */
class Expense extends Model
{
    use BranchAware, LogsActivity;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_PAID = 'paid';
    public const STATUS_VOID = 'void';

    public const STATUSES = [
        self::STATUS_DRAFT => 'Draft',
        self::STATUS_SUBMITTED => 'Awaiting approval',
        self::STATUS_APPROVED => 'Approved (unpaid)',
        self::STATUS_REJECTED => 'Rejected',
        self::STATUS_PAID => 'Paid',
        self::STATUS_VOID => 'Void',
    ];

    protected $attributes = ['status' => self::STATUS_DRAFT, 'tax_category' => 'exempt', 'amounts_include_vat' => true, 'vat_amount' => 0];

    protected $fillable = [
        'number', 'expense_date', 'expense_category_id', 'account_id', 'supplier_id', 'payee_name',
        'payee_kra_pin', 'reference', 'location_id', 'branch_id', 'description', 'tax_category',
        'amounts_include_vat', 'net_amount', 'vat_amount', 'total_amount', 'status', 'payment_method',
        'paid_from_account_id', 'payment_reference', 'paid_date', 'submitted_by', 'approved_by',
        'approved_at', 'rejected_by', 'rejected_at', 'rejection_reason', 'attachments', 'notes',
        'created_by', 'journal_entry_id', 'payment_journal_entry_id',
    ];

    protected $casts = [
        'expense_date' => 'date',
        'paid_date' => 'date',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
        'amounts_include_vat' => 'boolean',
        'net_amount' => 'decimal:2',
        'vat_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'attachments' => 'array',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function paidFromAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'paid_from_account_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function paymentJournalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'payment_journal_entry_id');
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [self::STATUS_DRAFT, self::STATUS_REJECTED], true);
    }

    public function expenseAccountId(): ?int
    {
        return $this->account_id ?: $this->category?->account_id;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
