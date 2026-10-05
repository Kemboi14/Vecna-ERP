<?php

namespace Modules\Sales\Models;

use App\Models\User;
use App\Traits\BranchAware;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Core\Support\Money;
use Modules\Finance\Models\Account;
use Modules\Finance\Models\JournalEntry;
use Modules\Sales\Models\Concerns\HasDocumentLines;

/**
 * Customer payment (morph alias "customer_payment"). Posted by Modules\Sales\Services\PaymentService.
 * The whole amount is credited to Accounts Receivable; amount_unallocated is customer credit.
 */
class Receipt extends Model
{
    use BranchAware, HasDocumentLines;

    public const STATUS_POSTED = 'posted';
    public const STATUS_VOID = 'void';

    public const STATUSES = [
        self::STATUS_POSTED => 'Posted',
        self::STATUS_VOID => 'Void',
    ];

    public const STATUS_COLORS = [
        self::STATUS_POSTED => 'success',
        self::STATUS_VOID => 'gray',
    ];

    protected $attributes = [
        'status' => self::STATUS_POSTED,
        'amount_allocated' => 0,
        'amount_unallocated' => 0,
    ];

    protected $fillable = ['customer_id', 'branch_id', 'receipt_date', 'amount', 'method', 'reference', 'account_id', 'notes'];

    protected $casts = [
        'receipt_date' => 'date',
        'amount' => 'decimal:2',
        'amount_allocated' => 'decimal:2',
        'amount_unallocated' => 'decimal:2',
        'voided_at' => 'datetime',
    ];

    public function allocations(): HasMany
    {
        return $this->hasMany(ReceiptAllocation::class);
    }

    public function activeAllocations(): HasMany
    {
        return $this->allocations()->whereNull('reversed_at');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function isEditable(): bool
    {
        return false; // posted on creation; corrections are made by voiding
    }

    public function isVoid(): bool
    {
        return $this->status === self::STATUS_VOID;
    }

    public function methodLabel(): string
    {
        return (string) config("vecna.payment_methods.{$this->method}.label", ucfirst((string) $this->method));
    }

    /** Recompute allocated/unallocated amounts from active allocations. */
    public function refreshAllocation(): static
    {
        $allocated = $this->isVoid() ? 0.0 : Money::round((float) $this->activeAllocations()->sum('amount'));

        $this->forceFill([
            'amount_allocated' => $allocated,
            'amount_unallocated' => $this->isVoid() ? 0 : Money::round((float) $this->amount - $allocated),
        ]);

        if ($this->isDirty()) {
            $this->save();
        }

        return $this;
    }
}
