<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceItem extends Model
{
    protected $fillable = [
        'invoice_id',
        'product_id',
        'description',
        'notes',
        'quantity',
        'unit',
        'unit_price',
        'discount_percentage',
        'discount_amount',
        'net_amount',
        'vat_applicable',
        'vat_rate',
        'vat_amount',
        'gross_amount',
        'revenue_account_id',
        'vat_account_id',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
        'unit_price' => 'decimal:2',
        'discount_percentage' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'net_amount' => 'decimal:2',
        'vat_rate' => 'decimal:4',
        'vat_amount' => 'decimal:2',
        'gross_amount' => 'decimal:2',
        'vat_applicable' => 'boolean',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(\Modules\Inventory\Models\Product::class);
    }

    public function revenueAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'revenue_account_id');
    }

    public function vatAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'vat_account_id');
    }

    public function getFormattedUnitPrice(): string
    {
        return 'KES ' . number_format($this->unit_price, 2);
    }

    public function getFormattedNetAmount(): string
    {
        return 'KES ' . number_format($this->net_amount, 2);
    }

    public function getFormattedVatAmount(): string
    {
        return 'KES ' . number_format($this->vat_amount, 2);
    }

    public function getFormattedGrossAmount(): string
    {
        return 'KES ' . number_format($this->gross_amount, 2);
    }

    public function getTaxDescription(): string
    {
        if (!$this->vat_applicable) {
            return 'VAT Exempt';
        }
        
        return 'VAT @ ' . ($this->vat_rate * 100) . '%';
    }

    public function calculateAmounts(): void
    {
        $lineTotal = $this->unit_price * $this->quantity;
        $discountAmount = $lineTotal * ($this->discount_percentage / 100);
        $netAmount = $lineTotal - $discountAmount;
        
        $vatAmount = $this->vat_applicable ? $netAmount * $this->vat_rate : 0;
        $grossAmount = $netAmount + $vatAmount;

        $this->update([
            'discount_amount' => $discountAmount,
            'net_amount' => $netAmount,
            'vat_amount' => $vatAmount,
            'gross_amount' => $grossAmount,
        ]);
    }
}
