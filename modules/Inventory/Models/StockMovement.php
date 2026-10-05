<?php

namespace Modules\Inventory\Models;

use App\Models\User;
use App\Traits\BranchAware;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Immutable stock ledger row. Quantity is signed (+ in, - out).
 */
class StockMovement extends Model
{
    use BranchAware;

    public const TYPES = [
        'opening' => 'Opening stock',
        'purchase_receipt' => 'Goods received',
        'purchase_return' => 'Return to supplier',
        'sale' => 'Sale',
        'sale_return' => 'Customer return',
        'transfer_in' => 'Transfer in',
        'transfer_out' => 'Transfer out',
        'adjustment_in' => 'Adjustment (increase)',
        'adjustment_out' => 'Adjustment (decrease)',
    ];

    protected $fillable = [
        'product_id', 'location_id', 'branch_id', 'type', 'quantity', 'unit_cost', 'total_cost',
        'balance_after', 'reference_type', 'reference_id', 'reference_number', 'notes', 'user_id', 'occurred_at',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'unit_cost' => 'decimal:4',
        'total_cost' => 'decimal:2',
        'balance_after' => 'decimal:3',
        'occurred_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \RuntimeException('Stock movements are immutable.'));
        static::deleting(fn () => throw new \RuntimeException('Stock movements are immutable.'));
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}
