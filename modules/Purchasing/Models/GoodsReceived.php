<?php

namespace Modules\Purchasing\Models;

use App\Models\User;
use App\Traits\BranchAware;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\CRM\Models\Supplier;
use Modules\Finance\Models\JournalEntry;
use Modules\Inventory\Models\Location;

/**
 * Goods received note. Posted by Modules\Purchasing\Services\GoodsReceiptService::receive().
 */
class GoodsReceived extends Model
{
    use BranchAware;

    protected $table = 'goods_received';

    public const STATUS_DRAFT = 'draft';
    public const STATUS_POSTED = 'posted';
    public const STATUS_VOID = 'void';

    public const STATUSES = [
        self::STATUS_DRAFT => 'Draft',
        self::STATUS_POSTED => 'Received',
        self::STATUS_VOID => 'Void',
    ];

    public const STATUS_COLORS = [
        self::STATUS_DRAFT => 'gray',
        self::STATUS_POSTED => 'success',
        self::STATUS_VOID => 'danger',
    ];

    public const BILLING_NOT_BILLED = 'not_billed';
    public const BILLING_PARTIAL = 'partially_billed';
    public const BILLING_BILLED = 'billed';

    public const BILLING_STATUSES = [
        self::BILLING_NOT_BILLED => 'Not billed',
        self::BILLING_PARTIAL => 'Partially billed',
        self::BILLING_BILLED => 'Fully billed',
    ];

    protected $attributes = [
        'status' => self::STATUS_DRAFT,
        'billing_status' => self::BILLING_NOT_BILLED,
        'total_value' => 0,
    ];

    protected $fillable = [
        'number', 'purchase_order_id', 'supplier_id', 'location_id', 'branch_id', 'received_date',
        'delivery_note_number', 'notes', 'created_by',
    ];

    protected $casts = [
        'received_date' => 'date',
        'posted_at' => 'datetime',
        'voided_at' => 'datetime',
        'total_value' => 'decimal:2',
    ];

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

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
        return $this->hasMany(GoodsReceivedItem::class)->orderBy('line_no')->orderBy('id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isPosted(): bool
    {
        return $this->status === self::STATUS_POSTED;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? (string) $this->status;
    }

    public function hasBilledLines(): bool
    {
        return $this->items()->where('quantity_billed', '>', 0)->exists();
    }
}
