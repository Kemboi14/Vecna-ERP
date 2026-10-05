<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Sales\Models\Concerns\IsSalesLine;

class CreditNoteItem extends Model
{
    use IsSalesLine;

    protected $attributes = ['discount_percent' => 0, 'tax_category' => 'standard', 'vat_rate' => 0, 'restock' => false, 'cost_total' => 0];

    protected $fillable = [
        'credit_note_id', 'invoice_item_id', 'line_no', 'product_id', 'description', 'quantity', 'unit_price',
        'discount_percent', 'tax_category', 'vat_rate', 'net_amount', 'vat_amount', 'line_total', 'restock',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'unit_price' => 'decimal:2',
        'discount_percent' => 'decimal:2',
        'vat_rate' => 'decimal:4',
        'net_amount' => 'decimal:2',
        'vat_amount' => 'decimal:2',
        'line_total' => 'decimal:2',
        'restock' => 'boolean',
        'unit_cost' => 'decimal:4',
        'cost_total' => 'decimal:2',
    ];

    public function creditNote(): BelongsTo
    {
        return $this->belongsTo(CreditNote::class);
    }

    public function invoiceItem(): BelongsTo
    {
        return $this->belongsTo(InvoiceItem::class);
    }
}
