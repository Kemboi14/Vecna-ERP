<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Sales\Models\Concerns\IsSalesLine;

class OrderItem extends Model
{
    use IsSalesLine;

    protected $attributes = [
        'discount_percent' => 0, 'discount_amount' => 0, 'tax_category' => 'standard', 'vat_rate' => 0, 'quantity_invoiced' => 0,
    ];

    protected $fillable = [
        'order_id', 'line_no', 'product_id', 'description', 'quantity', 'unit_price', 'discount_percent',
        'discount_amount', 'tax_category', 'vat_rate', 'net_amount', 'vat_amount', 'line_total',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'unit_price' => 'decimal:2',
        'discount_percent' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'vat_rate' => 'decimal:4',
        'net_amount' => 'decimal:2',
        'vat_amount' => 'decimal:2',
        'line_total' => 'decimal:2',
        'quantity_invoiced' => 'decimal:3',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
