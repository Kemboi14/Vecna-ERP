<?php

namespace Modules\Purchasing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Inventory\Models\Product;

/**
 * Purchase order line. unit_cost excludes VAT; net_amount is after the line discount.
 */
class PurchaseOrderItem extends Model
{
    protected $attributes = [
        'line_no' => 1,
        'quantity_received' => 0,
        'quantity_billed' => 0,
        'discount_percent' => 0,
        'tax_category' => 'standard',
        'net_amount' => 0,
        'vat_amount' => 0,
        'total_amount' => 0,
    ];

    protected $fillable = [
        'purchase_order_id', 'line_no', 'product_id', 'description', 'quantity', 'unit_cost',
        'discount_percent', 'tax_category', 'net_amount', 'vat_amount', 'total_amount',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'quantity_received' => 'decimal:3',
        'quantity_billed' => 'decimal:3',
        'unit_cost' => 'decimal:4',
        'discount_percent' => 'decimal:2',
        'net_amount' => 'decimal:2',
        'vat_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
    ];

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function receivedItems(): HasMany
    {
        return $this->hasMany(GoodsReceivedItem::class);
    }

    public function isStockItem(): bool
    {
        return (bool) $this->product?->isStockItem();
    }

    /** Net unit cost after the line discount (what stock is received at). */
    public function effectiveUnitCost(): float
    {
        $qty = (float) $this->quantity;

        return $qty > 0 ? round((float) $this->net_amount / $qty, 4) : (float) $this->unit_cost;
    }

    public function outstandingToReceive(): float
    {
        return max(0.0, round((float) $this->quantity - (float) $this->quantity_received, 3));
    }

    public function outstandingToBill(): float
    {
        return max(0.0, round((float) $this->quantity - (float) $this->quantity_billed, 3));
    }
}
