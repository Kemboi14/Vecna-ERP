<?php

namespace Modules\Purchasing\Models;

use App\Models\User;
use App\Traits\BranchAware;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\CRM\Models\Supplier;
use Modules\Inventory\Models\Location;

/**
 * Purchase order. Workflow in Modules\Purchasing\Services\PurchaseOrderService:
 * draft -> approved -> sent -> partially_received -> received -> closed, or cancelled.
 * billing_status tracks how much of the order has been invoiced by the supplier.
 */
class PurchaseOrder extends Model
{
    use BranchAware;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_SENT = 'sent';
    public const STATUS_PARTIALLY_RECEIVED = 'partially_received';
    public const STATUS_RECEIVED = 'received';
    public const STATUS_CLOSED = 'closed';
    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_DRAFT => 'Draft',
        self::STATUS_APPROVED => 'Approved',
        self::STATUS_SENT => 'Sent to supplier',
        self::STATUS_PARTIALLY_RECEIVED => 'Partially received',
        self::STATUS_RECEIVED => 'Fully received',
        self::STATUS_CLOSED => 'Closed',
        self::STATUS_CANCELLED => 'Cancelled',
    ];

    public const STATUS_COLORS = [
        self::STATUS_DRAFT => 'gray',
        self::STATUS_APPROVED => 'info',
        self::STATUS_SENT => 'primary',
        self::STATUS_PARTIALLY_RECEIVED => 'warning',
        self::STATUS_RECEIVED => 'success',
        self::STATUS_CLOSED => 'gray',
        self::STATUS_CANCELLED => 'danger',
    ];

    public const BILLING_NOT_BILLED = 'not_billed';
    public const BILLING_PARTIAL = 'partially_billed';
    public const BILLING_BILLED = 'billed';

    public const BILLING_STATUSES = [
        self::BILLING_NOT_BILLED => 'Not billed',
        self::BILLING_PARTIAL => 'Partially billed',
        self::BILLING_BILLED => 'Fully billed',
    ];

    /** Statuses in which goods may be received and bills raised. */
    public const OPEN_STATUSES = [self::STATUS_APPROVED, self::STATUS_SENT, self::STATUS_PARTIALLY_RECEIVED, self::STATUS_RECEIVED];

    protected $attributes = [
        'status' => self::STATUS_DRAFT,
        'billing_status' => self::BILLING_NOT_BILLED,
        'subtotal' => 0,
        'discount_total' => 0,
        'vat_total' => 0,
        'total' => 0,
    ];

    protected $fillable = [
        'number', 'supplier_id', 'location_id', 'branch_id', 'order_date', 'expected_date',
        'supplier_reference', 'notes', 'terms', 'created_by',
    ];

    protected $casts = [
        'order_date' => 'date',
        'expected_date' => 'date',
        'approved_at' => 'datetime',
        'sent_at' => 'datetime',
        'closed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'subtotal' => 'decimal:2',
        'discount_total' => 'decimal:2',
        'vat_total' => 'decimal:2',
        'total' => 'decimal:2',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class)->orderBy('line_no')->orderBy('id');
    }

    public function goodsReceipts(): HasMany
    {
        return $this->hasMany(GoodsReceived::class);
    }

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN_STATUSES);
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? (string) $this->status;
    }

    /** True when at least one stock line still has quantity to receive. */
    public function hasOutstandingReceipts(): bool
    {
        return $this->items->contains(fn (PurchaseOrderItem $item) => $item->isStockItem() && $item->outstandingToReceive() > 0.0005);
    }
}
