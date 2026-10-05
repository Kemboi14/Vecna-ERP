<?php

namespace Modules\POS\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Inventory\Models\Product;

class SaleItem extends Model
{
    protected $table = 'sale_items';

    protected $attributes = [
        'product_type' => Product::TYPE_STOCK,
        'tax_category' => 'standard',
        'discount_percent' => 0,
        'discount_amount' => 0,
        'vat_rate' => 0,
        'unit_cost' => 0,
        'cost_total' => 0,
        'qty_refunded' => 0,
    ];

    protected $fillable = [
        'product_id', 'description', 'product_type', 'quantity', 'unit_price', 'list_price', 'discount_percent',
        'discount_amount', 'tax_category', 'vat_rate', 'net', 'vat', 'total', 'unit_cost', 'cost_total',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'unit_price' => 'decimal:2',
        'list_price' => 'decimal:2',
        'discount_percent' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'vat_rate' => 'decimal:4',
        'net' => 'decimal:2',
        'vat' => 'decimal:2',
        'total' => 'decimal:2',
        'unit_cost' => 'decimal:4',
        'cost_total' => 'decimal:2',
        'qty_refunded' => 'decimal:3',
    ];

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function refundableQuantity(): float
    {
        return round((float) $this->quantity - (float) $this->qty_refunded, 3);
    }
}
