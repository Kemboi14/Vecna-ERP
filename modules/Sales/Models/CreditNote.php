<?php

namespace Modules\Sales\Models;

use App\Models\User;
use App\Traits\BranchAware;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Finance\Models\JournalEntry;
use Modules\Inventory\Models\Location;
use Modules\Sales\Models\Concerns\HasDocumentLines;

/**
 * Credit note against an issued invoice. Issued on creation by CreditNoteService; can be voided.
 */
class CreditNote extends Model
{
    use BranchAware, HasDocumentLines;

    public const STATUS_ISSUED = 'issued';
    public const STATUS_VOID = 'void';

    public const STATUSES = [
        self::STATUS_ISSUED => 'Issued',
        self::STATUS_VOID => 'Void',
    ];

    public const STATUS_COLORS = [
        self::STATUS_ISSUED => 'success',
        self::STATUS_VOID => 'gray',
    ];

    public const REASONS = [
        'goods_returned' => 'Goods returned',
        'damaged' => 'Damaged / faulty goods',
        'pricing_error' => 'Pricing or invoicing error',
        'discount' => 'Discount after invoicing',
        'service_not_rendered' => 'Service not rendered',
        'other' => 'Other',
    ];

    protected $attributes = [
        'status' => self::STATUS_ISSUED,
        'prices_include_vat' => true,
        'subtotal' => 0,
        'vat_total' => 0,
        'total' => 0,
        'amount_applied' => 0,
        'cost_total' => 0,
    ];

    protected $fillable = ['invoice_id', 'customer_id', 'branch_id', 'restock_location_id', 'credit_date', 'reason', 'notes'];

    protected $casts = [
        'credit_date' => 'date',
        'prices_include_vat' => 'boolean',
        'subtotal' => 'decimal:2',
        'vat_total' => 'decimal:2',
        'total' => 'decimal:2',
        'amount_applied' => 'decimal:2',
        'cost_total' => 'decimal:2',
        'issued_at' => 'datetime',
        'voided_at' => 'datetime',
        'etims_signed_at' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(CreditNoteItem::class)->orderBy('line_no');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class)->withTrashed();
    }

    public function restockLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'restock_location_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function isEditable(): bool
    {
        return false; // issued on creation; corrections are made by voiding
    }

    public function isVoid(): bool
    {
        return $this->status === self::STATUS_VOID;
    }

    public function reasonLabel(): string
    {
        return self::REASONS[$this->reason] ?? (string) $this->reason;
    }

    /** Part of the credit that did not reduce the invoice (it stays as customer credit). */
    public function unappliedAmount(): float
    {
        return round((float) $this->total - (float) $this->amount_applied, 2);
    }
}
