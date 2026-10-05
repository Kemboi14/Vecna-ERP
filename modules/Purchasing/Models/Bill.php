<?php

namespace Modules\Purchasing\Models;

use App\Models\User;
use App\Traits\BranchAware;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\CRM\Models\Supplier;
use Modules\Finance\Models\JournalEntry;
use Modules\Inventory\Models\Location;

/**
 * Supplier bill (the supplier's tax invoice) recorded in Accounts Payable.
 * Workflow in Modules\Purchasing\Services\BillService: draft -> posted -> partially_paid -> paid, or void.
 */
class Bill extends Model
{
    use BranchAware;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_POSTED = 'posted';
    public const STATUS_PARTIALLY_PAID = 'partially_paid';
    public const STATUS_PAID = 'paid';
    public const STATUS_VOID = 'void';

    public const STATUSES = [
        self::STATUS_DRAFT => 'Draft',
        self::STATUS_POSTED => 'Posted (unpaid)',
        self::STATUS_PARTIALLY_PAID => 'Partially paid',
        self::STATUS_PAID => 'Paid',
        self::STATUS_VOID => 'Void',
    ];

    public const STATUS_COLORS = [
        self::STATUS_DRAFT => 'gray',
        self::STATUS_POSTED => 'warning',
        self::STATUS_PARTIALLY_PAID => 'info',
        self::STATUS_PAID => 'success',
        self::STATUS_VOID => 'danger',
    ];

    /** Bills that still carry an amount owed. */
    public const OPEN_STATUSES = [self::STATUS_POSTED, self::STATUS_PARTIALLY_PAID];

    protected $attributes = [
        'status' => self::STATUS_DRAFT,
        'subtotal' => 0,
        'discount_total' => 0,
        'vat_total' => 0,
        'total' => 0,
        'withholding_tax_amount' => 0,
        'amount_payable' => 0,
        'amount_paid' => 0,
        'balance_due' => 0,
    ];

    protected $fillable = [
        'number', 'supplier_id', 'purchase_order_id', 'goods_received_id', 'location_id', 'branch_id',
        'supplier_invoice_number', 'supplier_invoice_date', 'bill_date', 'due_date',
        'withholding_tax_amount', 'notes', 'created_by',
    ];

    protected $casts = [
        'supplier_invoice_date' => 'date',
        'bill_date' => 'date',
        'due_date' => 'date',
        'posted_at' => 'datetime',
        'voided_at' => 'datetime',
        'subtotal' => 'decimal:2',
        'discount_total' => 'decimal:2',
        'vat_total' => 'decimal:2',
        'total' => 'decimal:2',
        'withholding_tax_amount' => 'decimal:2',
        'amount_payable' => 'decimal:2',
        'amount_paid' => 'decimal:2',
        'balance_due' => 'decimal:2',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function goodsReceived(): BelongsTo
    {
        return $this->belongsTo(GoodsReceived::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(BillItem::class)->orderBy('line_no')->orderBy('id');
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

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN_STATUSES)->where('balance_due', '>', 0);
    }

    public function scopeOverdue(Builder $query, \DateTimeInterface|string|null $asOf = null): Builder
    {
        return $query->open()->whereDate('due_date', '<', $asOf ?? today());
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true) && (float) $this->balance_due > 0;
    }

    public function isOverdue(): bool
    {
        return $this->isOpen() && $this->due_date?->lt(today());
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? (string) $this->status;
    }

    /** Sum of allocations from payments that are not void. */
    public function paidFromAllocations(): float
    {
        return round((float) $this->allocations()
            ->whereHas('payment', fn (Builder $q) => $q->withoutGlobalScopes()->where('status', '!=', BillPayment::STATUS_VOID))
            ->sum('amount'), 2);
    }
}
