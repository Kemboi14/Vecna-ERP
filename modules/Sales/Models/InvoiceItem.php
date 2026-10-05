<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Sales\Models\Concerns\IsSalesLine;

class InvoiceItem extends Model
{
    use IsSalesLine;

    protected $attributes = [
        'discount_percent' => 0, 'discount_amount' => 0, 'tax_category' => 'standard', 'vat_rate' => 0,
        'cost_total' => 0, 'quantity_credited' => 0,
    ];

    protected $fillable = [
        'invoice_id', 'line_no', 'product_id', 'order_item_id', 'description', 'quantity', 'unit_price',
        'discount_percent', 'discount_amount', 'tax_category', 'vat_rate', 'net_amount', 'vat_amount', 'line_total',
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
        'unit_cost' => 'decimal:4',
        'cost_total' => 'decimal:2',
        'quantity_credited' => 'decimal:3',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function creditNoteItems(): HasMany
    {
        return $this->hasMany(CreditNoteItem::class);
    }

    public function remainingQuantity(): float
    {
        return round((float) $this->quantity - (float) $this->quantity_credited, 3);
    }
}
