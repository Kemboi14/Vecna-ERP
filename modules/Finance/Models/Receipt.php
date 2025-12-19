<?php

namespace Modules\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Receipt extends Model
{
    protected $fillable = [
        'receipt_number',
        'receipt_type',
        'customer_name',
        'customer_phone',
        'customer_email',
        'receipt_date',
        'total_amount',
        'vat_amount',
        'net_amount',
        'payment_method',
        'payment_reference',
        'vat_applicable',
        'vat_rate',
        'invoice_id',
        'sale_id',
        'location_id',
        'created_by',
        'notes',
        'payment_details',
    ];

    protected $casts = [
        'receipt_date' => 'date',
        'total_amount' => 'decimal:2',
        'vat_amount' => 'decimal:2',
        'net_amount' => 'decimal:2',
        'vat_rate' => 'decimal:4',
        'vat_applicable' => 'boolean',
        'payment_details' => 'array',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(\Modules\POS\Models\Sale::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(\Modules\Inventory\Models\Location::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeByType($query, string $type)
    {
        return $query->where('receipt_type', $type);
    }

    public function scopeByDateRange($query, $startDate, $endDate)
    {
        return $query->where('receipt_date', '>=', $startDate)
                    ->where('receipt_date', '<=', $endDate);
    }

    public function scopeByPaymentMethod($query, string $method)
    {
        return $query->where('payment_method', $method);
    }

    public function getReceiptTypeDescription(): string
    {
        return match($this->receipt_type) {
            'sale' => 'Sale Receipt',
            'payment' => 'Payment Receipt',
            'refund' => 'Refund Receipt',
            default => ucfirst($this->receipt_type) . ' Receipt',
        };
    }

    public function getPaymentMethodDescription(): string
    {
        return match($this->payment_method) {
            'cash' => 'Cash',
            'mpesa' => 'M-Pesa',
            'bank_transfer' => 'Bank Transfer',
            'card' => 'Card Payment',
            'cheque' => 'Cheque',
            default => ucfirst($this->payment_method),
        };
    }

    public function getFormattedTotalAmount(): string
    {
        return 'KES ' . number_format($this->total_amount, 2);
    }

    public function getFormattedVatAmount(): string
    {
        return 'KES ' . number_format($this->vat_amount, 2);
    }

    public function getFormattedNetAmount(): string
    {
        return 'KES ' . number_format($this->net_amount, 2);
    }

    public function getTaxDescription(): string
    {
        if (!$this->vat_applicable) {
            return 'VAT Exempt';
        }
        
        return 'VAT @ ' . ($this->vat_rate * 100) . '%';
    }

    public static function generateReceiptNumber(): string
    {
        $prefix = 'RCT';
        $year = date('Y');
        $month = date('m');
        $sequence = static::whereYear('receipt_date', $year)
                          ->whereMonth('receipt_date', $month)
                          ->count() + 1;
        
        return sprintf('%s%s%s-%04d', $prefix, $year, $month, $sequence);
    }

    public static function createFromSale($sale): Receipt
    {
        $receiptNumber = static::generateReceiptNumber();
        
        return static::create([
            'receipt_number' => $receiptNumber,
            'receipt_type' => 'sale',
            'customer_name' => 'Cash Customer',
            'receipt_date' => $sale->created_at->toDateString(),
            'total_amount' => $sale->payable_amount,
            'vat_amount' => 0, // Calculate based on sale items
            'net_amount' => $sale->total_amount - $sale->discount_amount,
            'payment_method' => $sale->payment_method,
            'payment_reference' => $sale->invoice_no,
            'vat_applicable' => true,
            'vat_rate' => 0.1600,
            'sale_id' => $sale->id,
            'location_id' => $sale->location_id,
            'created_by' => $sale->user_id,
            'payment_details' => [
                'sale_items' => $sale->items->map(function($item) {
                    return [
                        'product_name' => $item->product->name,
                        'quantity' => $item->quantity,
                        'unit_price' => $item->unit_price,
                        'subtotal' => $item->subtotal,
                    ];
                }),
            ],
        ]);
    }
}
