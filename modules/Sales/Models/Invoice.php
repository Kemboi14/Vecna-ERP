<?php

namespace Modules\Sales\Models;

use App\Models\User;
use App\Traits\BranchAware;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Support\Money;
use Modules\Finance\Models\JournalEntry;
use Modules\Sales\Models\Concerns\HasDocumentLines;

/**
 * Tax invoice. Workflow lives in Modules\Sales\Services\InvoiceService.
 *
 * Money columns: subtotal (net), vat_total, total (gross); amount_paid = active receipt
 * allocations; amount_credited = issued credit notes; balance_due = what is still owed.
 */
class Invoice extends Model
{
    use SoftDeletes, BranchAware, HasDocumentLines;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_ISSUED = 'issued';
    public const STATUS_PARTIALLY_PAID = 'partially_paid';
    public const STATUS_PAID = 'paid';
    public const STATUS_OVERDUE = 'overdue';
    public const STATUS_CREDITED = 'credited';
    public const STATUS_VOID = 'void';

    public const STATUSES = [
        self::STATUS_DRAFT => 'Draft',
        self::STATUS_ISSUED => 'Issued',
        self::STATUS_PARTIALLY_PAID => 'Partially paid',
        self::STATUS_PAID => 'Paid',
        self::STATUS_OVERDUE => 'Overdue',
        self::STATUS_CREDITED => 'Credited',
        self::STATUS_VOID => 'Void',
    ];

    public const STATUS_COLORS = [
        self::STATUS_DRAFT => 'gray',
        self::STATUS_ISSUED => 'info',
        self::STATUS_PARTIALLY_PAID => 'warning',
        self::STATUS_PAID => 'success',
        self::STATUS_OVERDUE => 'danger',
        self::STATUS_CREDITED => 'primary',
        self::STATUS_VOID => 'gray',
    ];

    /** Issued invoices that still have money owing. */
    public const OPEN_STATUSES = [self::STATUS_ISSUED, self::STATUS_PARTIALLY_PAID, self::STATUS_OVERDUE];

    /** Invoices that are on the customer's account (issued, whatever their payment state). */
    public const POSTED_STATUSES = [
        self::STATUS_ISSUED, self::STATUS_PARTIALLY_PAID, self::STATUS_PAID, self::STATUS_OVERDUE, self::STATUS_CREDITED,
    ];

    protected $attributes = [
        'status' => self::STATUS_DRAFT,
        'prices_include_vat' => true,
        'subtotal' => 0,
        'discount_total' => 0,
        'vat_total' => 0,
        'total' => 0,
        'amount_paid' => 0,
        'amount_credited' => 0,
        'balance_due' => 0,
        'cost_total' => 0,
    ];

    protected $fillable = [
        'customer_id', 'order_id', 'quotation_id', 'branch_id', 'location_id', 'issue_date', 'due_date',
        'prices_include_vat', 'reference', 'notes', 'terms',
    ];

    protected $casts = [
        'issue_date' => 'date',
        'due_date' => 'date',
        'prices_include_vat' => 'boolean',
        'subtotal' => 'decimal:2',
        'discount_total' => 'decimal:2',
        'vat_total' => 'decimal:2',
        'total' => 'decimal:2',
        'amount_paid' => 'decimal:2',
        'amount_credited' => 'decimal:2',
        'balance_due' => 'decimal:2',
        'cost_total' => 'decimal:2',
        'issued_at' => 'datetime',
        'paid_at' => 'datetime',
        'voided_at' => 'datetime',
        'etims_signed_at' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class)->orderBy('line_no');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(ReceiptAllocation::class);
    }

    public function activeAllocations(): HasMany
    {
        return $this->allocations()->whereNull('reversed_at');
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN_STATUSES)->where('balance_due', '>', 0);
    }

    public function scopePosted(Builder $query): Builder
    {
        return $query->whereIn('status', self::POSTED_STATUSES);
    }

    /** Computed overdue (independent of whether refreshStatus() has run today). */
    public function scopeOverdue(Builder $query, \DateTimeInterface|string|null $asOf = null): Builder
    {
        return $query->open()->whereDate('due_date', '<', $asOf ?? today());
    }

    public function isEditable(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isVoid(): bool
    {
        return $this->status === self::STATUS_VOID;
    }

    public function isPosted(): bool
    {
        return in_array($this->status, self::POSTED_STATUSES, true);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true) && (float) $this->balance_due > 0;
    }

    /** Gross amount not yet covered by credit notes (the most a new credit note can be). */
    public function uncreditedAmount(): float
    {
        return Money::round((float) $this->total - (float) $this->amount_credited);
    }

    public function daysOverdue(\DateTimeInterface|string|null $asOf = null): int
    {
        if (! $this->due_date) {
            return 0;
        }

        $asOf = \Illuminate\Support\Carbon::parse($asOf ?? today())->startOfDay();

        return max(0, (int) $this->due_date->copy()->startOfDay()->diffInDays($asOf, false));
    }

    /**
     * Recompute paid/credited/balance from allocations and credit notes and derive the status
     * (issued, partially_paid, paid, overdue, credited). Drafts and void invoices are untouched.
     */
    public function refreshStatus(): static
    {
        if (! $this->isPosted()) {
            return $this;
        }

        $paid = Money::round((float) $this->activeAllocations()->sum('amount'));
        $credited = Money::round((float) $this->creditNotes()->where('status', CreditNote::STATUS_ISSUED)->sum('total'));
        $balance = Money::round(max(0, (float) $this->total - $paid - $credited));

        $status = match (true) {
            $balance <= 0 && $paid <= 0 && $credited > 0 => self::STATUS_CREDITED,
            $balance <= 0 => self::STATUS_PAID,
            $this->due_date !== null && $this->due_date->lt(today()) => self::STATUS_OVERDUE,
            $paid > 0 || $credited > 0 => self::STATUS_PARTIALLY_PAID,
            default => self::STATUS_ISSUED,
        };

        $this->forceFill([
            'amount_paid' => $paid,
            'amount_credited' => $credited,
            'balance_due' => $balance,
            'status' => $status,
            'paid_at' => $status === self::STATUS_PAID ? ($this->paid_at ?? now()) : null,
        ]);

        if ($this->isDirty()) {
            $this->save();
        }

        return $this;
    }
}
