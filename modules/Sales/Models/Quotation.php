<?php

namespace Modules\Sales\Models;

use App\Traits\BranchAware;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Sales\Models\Concerns\HasDocumentLines;

/**
 * Price offer to a customer. Workflow (Modules\Sales\Services\QuotationService):
 * draft -> sent -> accepted | declined | expired; accepted/sent -> converted (order or invoice).
 */
class Quotation extends Model
{
    use SoftDeletes, BranchAware, HasDocumentLines;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_SENT = 'sent';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_DECLINED = 'declined';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_CONVERTED = 'converted';

    public const STATUSES = [
        self::STATUS_DRAFT => 'Draft',
        self::STATUS_SENT => 'Sent',
        self::STATUS_ACCEPTED => 'Accepted',
        self::STATUS_DECLINED => 'Declined',
        self::STATUS_EXPIRED => 'Expired',
        self::STATUS_CONVERTED => 'Converted',
    ];

    public const STATUS_COLORS = [
        self::STATUS_DRAFT => 'gray',
        self::STATUS_SENT => 'info',
        self::STATUS_ACCEPTED => 'success',
        self::STATUS_DECLINED => 'danger',
        self::STATUS_EXPIRED => 'warning',
        self::STATUS_CONVERTED => 'primary',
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
        'customer_id', 'branch_id', 'location_id', 'issue_date', 'valid_until', 'prices_include_vat',
        'reference', 'notes', 'terms',
    ];

    protected $casts = [
        'issue_date' => 'date',
        'valid_until' => 'date',
        'prices_include_vat' => 'boolean',
        'subtotal' => 'decimal:2',
        'discount_total' => 'decimal:2',
        'vat_total' => 'decimal:2',
        'total' => 'decimal:2',
        'sent_at' => 'datetime',
        'accepted_at' => 'datetime',
        'declined_at' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(QuotationItem::class)->orderBy('line_no');
    }

    public function convertedOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'converted_order_id');
    }

    public function convertedInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'converted_invoice_id');
    }

    public function isEditable(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function canBeConverted(): bool
    {
        return in_array($this->status, [self::STATUS_SENT, self::STATUS_ACCEPTED], true);
    }

    public function isExpired(): bool
    {
        return $this->valid_until !== null && $this->valid_until->lt(today());
    }
}
