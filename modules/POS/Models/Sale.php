<?php

namespace Modules\POS\Models;

use App\Models\User;
use App\Traits\BranchAware;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\CRM\Models\Customer;
use Modules\Finance\Models\JournalEntry;
use Modules\Inventory\Models\Location;

/**
 * Completed POS sale. Created only by CheckoutService; changed only by VoidService and
 * RefundService (immutable otherwise).
 */
class Sale extends Model
{
    use BranchAware;

    public const STATUS_COMPLETED = 'completed';
    public const STATUS_VOIDED = 'voided';
    public const STATUS_PARTIALLY_REFUNDED = 'partially_refunded';
    public const STATUS_REFUNDED = 'refunded';

    public const STATUSES = [
        self::STATUS_COMPLETED => 'Completed',
        self::STATUS_PARTIALLY_REFUNDED => 'Partially refunded',
        self::STATUS_REFUNDED => 'Refunded',
        self::STATUS_VOIDED => 'Voided',
    ];

    public const STATUS_COLORS = [
        self::STATUS_COMPLETED => 'success',
        self::STATUS_PARTIALLY_REFUNDED => 'warning',
        self::STATUS_REFUNDED => 'gray',
        self::STATUS_VOIDED => 'danger',
    ];

    public const WALK_IN = 'Walk-in customer';

    protected $table = 'sales';

    protected $attributes = [
        'status' => self::STATUS_COMPLETED,
        'prices_include_vat' => true,
        'subtotal' => 0,
        'discount_total' => 0,
        'vat_total' => 0,
        'total' => 0,
        'cost_total' => 0,
        'amount_tendered' => 0,
        'change_due' => 0,
        'refunded_total' => 0,
    ];

    /** Everything is system-set by the services (forceFill); nothing is user mass-assignable. */
    protected $fillable = ['notes'];

    protected $casts = [
        'sold_at' => 'datetime',
        'voided_at' => 'datetime',
        'last_refunded_at' => 'datetime',
        'etims_submitted_at' => 'datetime',
        'prices_include_vat' => 'boolean',
        'subtotal' => 'decimal:2',
        'discount_total' => 'decimal:2',
        'vat_total' => 'decimal:2',
        'total' => 'decimal:2',
        'cost_total' => 'decimal:2',
        'amount_tendered' => 'decimal:2',
        'change_due' => 'decimal:2',
        'refunded_total' => 'decimal:2',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SalePayment::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(PosRefund::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(PosShift::class, 'shift_id');
    }

    public function register(): BelongsTo
    {
        return $this->belongsTo(PosRegister::class, 'register_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function scopeCompleted(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_COMPLETED, self::STATUS_PARTIALLY_REFUNDED, self::STATUS_REFUNDED]);
    }

    public function isVoided(): bool
    {
        return $this->status === self::STATUS_VOIDED;
    }

    public function canBeVoided(): bool
    {
        return $this->status === self::STATUS_COMPLETED && (float) $this->refunded_total == 0.0;
    }

    public function canBeRefunded(): bool
    {
        return in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_PARTIALLY_REFUNDED], true);
    }

    public function counterpartyName(): string
    {
        return $this->customer_name ?: self::WALK_IN;
    }

    /** Money actually kept (applied payments less refunds). */
    public function netReceived(): float
    {
        return round((float) $this->total - (float) $this->refunded_total, 2);
    }
}
