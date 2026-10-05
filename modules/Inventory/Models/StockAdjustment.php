<?php

namespace Modules\Inventory\Models;

use App\Models\User;
use App\Traits\BranchAware;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockAdjustment extends Model
{
    use BranchAware;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_POSTED = 'posted';

    public const REASONS = [
        'opening_stock' => 'Opening stock',
        'stock_count' => 'Stock count variance',
        'damage' => 'Damaged goods',
        'expiry' => 'Expired goods',
        'theft' => 'Theft / loss',
        'internal_use' => 'Internal use',
        'other' => 'Other',
    ];

    protected $attributes = ['status' => self::STATUS_DRAFT, 'total_value' => 0];

    protected $fillable = [
        'number', 'location_id', 'branch_id', 'adjustment_date', 'reason', 'status', 'notes',
        'total_value', 'created_by', 'posted_by', 'posted_at',
    ];

    protected $casts = [
        'adjustment_date' => 'date',
        'posted_at' => 'datetime',
        'total_value' => 'decimal:2',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(StockAdjustmentItem::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }
}
