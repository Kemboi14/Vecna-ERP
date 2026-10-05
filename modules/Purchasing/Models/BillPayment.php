<?php

namespace Modules\Purchasing\Models;

use App\Models\User;
use App\Traits\BranchAware;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\CRM\Models\Supplier;
use Modules\Finance\Models\Account;
use Modules\Finance\Models\JournalEntry;

/**
 * Supplier payment (morph alias "supplier_payment"). Created and posted by
 * Modules\Purchasing\Services\SupplierPaymentService::pay(); any amount not allocated to bills
 * stays on the supplier account as an advance.
 */
class BillPayment extends Model
{
    use BranchAware;

    public const STATUS_POSTED = 'posted';
    public const STATUS_VOID = 'void';

    public const STATUSES = [
        self::STATUS_POSTED => 'Posted',
        self::STATUS_VOID => 'Void',
    ];

    public const STATUS_COLORS = [
        self::STATUS_POSTED => 'success',
        self::STATUS_VOID => 'danger',
    ];

    protected $attributes = [
        'status' => self::STATUS_POSTED,
        'allocated_amount' => 0,
        'unallocated_amount' => 0,
    ];

    protected $fillable = [
        'number', 'supplier_id', 'branch_id', 'payment_date', 'method', 'account_id', 'reference',
        'amount', 'notes', 'created_by',
    ];

    protected $casts = [
        'payment_date' => 'date',
        'posted_at' => 'datetime',
        'voided_at' => 'datetime',
        'amount' => 'decimal:2',
        'allocated_amount' => 'decimal:2',
        'unallocated_amount' => 'decimal:2',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(BillPaymentAllocation::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isVoid(): bool
    {
        return $this->status === self::STATUS_VOID;
    }

    public function methodLabel(): string
    {
        return (string) config("vecna.payment_methods.{$this->method}.label", $this->method);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? (string) $this->status;
    }
}
