<?php

namespace Modules\Purchasing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoodsReceivedItem extends Model
{
    protected $fillable = [
        'goods_received_id',
        'purchase_order_item_id',
        'product_id',
        'quantity_received',
        'unit_price',
        'location_id',
    ];

    protected $casts = [
        'quantity_received' => 'decimal:2',
        'unit_price' => 'decimal:2',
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
        return $this->belongsTo(\Modules\Inventory\Models\Product::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(\Modules\Inventory\Models\Location::class);
    }
}
