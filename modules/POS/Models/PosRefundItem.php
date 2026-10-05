<?php

namespace Modules\POS\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Inventory\Models\Product;

class PosRefundItem extends Model
{
    protected $table = 'pos_refund_items';

    protected $attributes = ['tax_category' => 'standard', 'unit_cost' => 0, 'cost_total' => 0];

    protected $fillable = ['sale_item_id', 'product_id', 'quantity', 'tax_category', 'net', 'vat', 'total', 'unit_cost', 'cost_total'];

    protected $casts = [
        'quantity' => 'decimal:3',
        'net' => 'decimal:2',
        'vat' => 'decimal:2',
        'total' => 'decimal:2',
        'unit_cost' => 'decimal:4',
        'cost_total' => 'decimal:2',
    ];

    public function refund(): BelongsTo
    {
        return $this->belongsTo(PosRefund::class, 'refund_id');
    }

    public function saleItem(): BelongsTo
    {
        return $this->belongsTo(SaleItem::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
