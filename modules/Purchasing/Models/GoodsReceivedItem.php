<?php

namespace Modules\Purchasing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Inventory\Models\Product;

/**
 * GRN line. unit_cost is the net cost (excl. VAT) the stock was received at; bills clear
 * Goods Received Not Invoiced at this cost and post any price difference to purchase price variance.
 */
class GoodsReceivedItem extends Model
{
    protected $attributes = [
        'line_no' => 1,
        'quantity_billed' => 0,
        'line_total' => 0,
        'value_billed' => 0,
        'tax_category' => 'standard',
    ];

    protected $fillable = [
        'goods_received_id', 'line_no', 'purchase_order_item_id', 'product_id', 'description',
        'quantity', 'unit_cost', 'line_total', 'tax_category',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'quantity_billed' => 'decimal:3',
        'unit_cost' => 'decimal:4',
        'line_total' => 'decimal:2',
        'value_billed' => 'decimal:2',
    ];

    public function goodsReceived(): BelongsTo
    {
        return $this->belongsTo(GoodsReceived::class);
    }

    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function outstandingToBill(): float
    {
        return max(0.0, round((float) $this->quantity - (float) $this->quantity_billed, 3));
    }
}
