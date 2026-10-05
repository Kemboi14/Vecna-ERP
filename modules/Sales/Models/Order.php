<?php

namespace Modules\Sales\Models;

use App\Models\User;
use App\Traits\BranchAware;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Sales\Models\Concerns\HasDocumentLines;

/**
 * Sales order. Workflow (Modules\Sales\Services\OrderService):
 * draft -> confirmed -> invoiced; draft/confirmed -> cancelled.
 */
class Order extends Model
{
    use SoftDeletes, BranchAware, HasDocumentLines;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_INVOICED = 'invoiced';
    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_DRAFT => 'Draft',
        self::STATUS_CONFIRMED => 'Confirmed',
        self::STATUS_INVOICED => 'Invoiced',
        self::STATUS_CANCELLED => 'Cancelled',
    ];

    public const STATUS_COLORS = [
        self::STATUS_DRAFT => 'gray',
        self::STATUS_CONFIRMED => 'info',
        self::STATUS_INVOICED => 'success',
        self::STATUS_CANCELLED => 'danger',
    ];

    protected $attributes = [
        'status' => self::STATUS_DRAFT,
        'prices_include_vat' => true,
        'subtotal' => 0,
        'discount_total' => 0,
        'vat_total' => 0,
        'total' => 0,
    ];

    protected $fillable = [
        'customer_id', 'quotation_id', 'branch_id', 'location_id', 'order_date', 'expected_delivery_date',
        'prices_include_vat', 'reference', 'notes', 'terms',
    ];

    protected $casts = [
        'order_date' => 'date',
        'expected_delivery_date' => 'date',
        'prices_include_vat' => 'boolean',
        'subtotal' => 'decimal:2',
        'discount_total' => 'decimal:2',
        'vat_total' => 'decimal:2',
        'total' => 'decimal:2',
        'confirmed_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('line_no');
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function isEditable(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }
}
