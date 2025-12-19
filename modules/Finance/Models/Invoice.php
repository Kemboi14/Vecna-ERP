<?php

namespace Modules\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Modules\Inventory\Models\Location;
use Modules\Inventory\Models\Product;

class Invoice extends Model
{
    protected $fillable = [
        'invoice_number',
        'customer_name',
        'customer_email',
        'customer_phone',
        'customer_address',
        'customer_tax_id',
        'invoice_date',
        'due_date',
        'status',
        'payment_status',
        'subtotal',
        'discount_amount',
        'vat_amount',
        'total_amount',
        'paid_amount',
        'balance_due',
        'vat_applicable',
        'vat_rate',
        'tax_period',
        'reference_document',
        'notes',
        'terms_conditions',
        'location_id',
        'created_by',
        'approved_by',
        'approved_at',
        'paid_date',
        'payment_method',
        'payment_reference',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'due_date' => 'date',
        'paid_date' => 'date',
        'subtotal' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'vat_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'balance_due' => 'decimal:2',
        'vat_rate' => 'decimal:4',
        'vat_applicable' => 'boolean',
        'approved_at' => 'datetime',
    ];

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class);
    }

    public function journalEntries(): MorphMany
    {
        return $this->morphMany(JournalEntry::class, 'reference');
    }

    public function scopeDraft($query)
    {
        return $query->where('status', 'draft');
    }

    public function scopeSent($query)
    {
        return $query->where('status', 'sent');
    }

    public function scopePaid($query)
    {
        return $query->where('payment_status', 'paid');
    }

    public function scopeUnpaid($query)
    {
        return $query->where('payment_status', 'unpaid');
    }

    public function scopeOverdue($query)
    {
        return $query->where('due_date', '<', now())
                    ->where('payment_status', '!=', 'paid');
    }

    public function scopeByCustomer($query, string $customerName)
    {
        return $query->where('customer_name', 'like', "%{$customerName}%");
    }

    public function scopeByDateRange($query, $startDate, $endDate)
    {
        return $query->where('invoice_date', '>=', $startDate)
                    ->where('invoice_date', '<=', $endDate);
    }

    public function canBeEdited(): bool
    {
        return in_array($this->status, ['draft']);
    }

    public function canBeSent(): bool
    {
        return in_array($this->status, ['draft']);
    }

    public function canBePaid(): bool
    {
        return in_array($this->status, ['sent']) && 
               in_array($this->payment_status, ['unpaid', 'partially_paid']);
    }

    public function canBeCancelled(): bool
    {
        return in_array($this->status, ['draft', 'sent']) && 
               $this->payment_status === 'unpaid';
    }

    public function isOverdue(): bool
    {
        return $this->due_date < now() && 
               !in_array($this->payment_status, ['paid']);
    }

    public function send(): void
    {
        $this->update(['status' => 'sent']);
    }

    public function approve(User $approvedBy): void
    {
        $this->update([
            'approved_by' => $approvedBy->id,
            'approved_at' => now(),
            'status' => 'sent',
        ]);
    }

    public function cancel(): void
    {
        $this->update(['status' => 'cancelled']);
    }

    public function addPayment(float $amount, string $paymentMethod, string $paymentReference = null): void
    {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Payment amount must be positive');
        }

        if ($amount > $this->balance_due) {
            throw new \InvalidArgumentException('Payment amount exceeds balance due');
        }

        $newPaidAmount = $this->paid_amount + $amount;
        $newBalanceDue = $this->balance_due - $amount;

        $paymentStatus = match(true) {
            $newBalanceDue <= 0 => 'paid',
            $newPaidAmount > 0 => 'partially_paid',
            default => 'unpaid',
        };

        $this->update([
            'paid_amount' => $newPaidAmount,
            'balance_due' => $newBalanceDue,
            'payment_status' => $paymentStatus,
            'paid_date' => $paymentStatus === 'paid' ? now() : $this->paid_date,
            'payment_method' => $paymentMethod,
            'payment_reference' => $paymentReference,
        ]);
    }

    public function generateReceiptNumber(): string
    {
        return 'RCT-' . date('Y') . '-' . str_pad($this->id, 6, '0', STR_PAD_LEFT);
    }

    public function createReceipt(): Receipt
    {
        return Receipt::create([
            'receipt_number' => $this->generateReceiptNumber(),
            'receipt_type' => 'payment',
            'customer_name' => $this->customer_name,
            'customer_phone' => $this->customer_phone,
            'customer_email' => $this->customer_email,
            'receipt_date' => now()->toDateString(),
            'total_amount' => $this->paid_amount,
            'vat_amount' => $this->vat_amount,
            'net_amount' => $this->total_amount - $this->vat_amount,
            'payment_method' => $this->payment_method,
            'payment_reference' => $this->payment_reference,
            'vat_applicable' => $this->vat_applicable,
            'vat_rate' => $this->vat_rate,
            'invoice_id' => $this->id,
            'location_id' => $this->location_id,
            'created_by' => $this->created_by,
        ]);
    }

    public function calculateTotals(): void
    {
        $subtotal = $this->items()->sum('net_amount');
        $totalVat = $this->items()->sum('vat_amount');
        $total = $subtotal + $totalVat;
        $balanceDue = $total - $this->paid_amount;

        $this->update([
            'subtotal' => $subtotal,
            'vat_amount' => $totalVat,
            'total_amount' => $total,
            'balance_due' => $balanceDue,
        ]);
    }

    public function addItem(array $itemData): InvoiceItem
    {
        $quantity = $itemData['quantity'];
        $unitPrice = $itemData['unit_price'];
        $discountPercentage = $itemData['discount_percentage'] ?? 0;
        $discountAmount = ($unitPrice * $quantity) * ($discountPercentage / 100);
        $netAmount = ($unitPrice * $quantity) - $discountAmount;
        
        $vatApplicable = $itemData['vat_applicable'] ?? $this->vat_applicable;
        $vatRate = $itemData['vat_rate'] ?? $this->vat_rate;
        $vatAmount = $vatApplicable ? $netAmount * $vatRate : 0;
        $grossAmount = $netAmount + $vatAmount;

        return $this->items()->create([
            'description' => $itemData['description'],
            'quantity' => $quantity,
            'unit' => $itemData['unit'] ?? 'pcs',
            'unit_price' => $unitPrice,
            'discount_percentage' => $discountPercentage,
            'discount_amount' => $discountAmount,
            'net_amount' => $netAmount,
            'vat_applicable' => $vatApplicable,
            'vat_rate' => $vatRate,
            'vat_amount' => $vatAmount,
            'gross_amount' => $grossAmount,
            'revenue_account_id' => $itemData['revenue_account_id'],
            'vat_account_id' => $itemData['vat_account_id'] ?? null,
            'product_id' => $itemData['product_id'] ?? null,
            'notes' => $itemData['notes'] ?? null,
        ]);
    }

    public static function generateInvoiceNumber(): string
    {
        $prefix = 'INV';
        $year = date('Y');
        $month = date('m');
        $sequence = static::whereYear('invoice_date', $year)
                          ->whereMonth('invoice_date', $month)
                          ->count() + 1;
        
        return sprintf('%s%s%s-%04d', $prefix, $year, $month, $sequence);
    }

    public static function createFromSale($sale): Invoice
    {
        $invoiceNumber = static::generateInvoiceNumber();
        $dueDate = now()->addDays(30); // 30 days payment terms
        
        $invoice = static::create([
            'invoice_number' => $invoiceNumber,
            'customer_name' => 'Cash Customer', // POS sales are typically cash
            'invoice_date' => $sale->created_at->toDateString(),
            'due_date' => $dueDate,
            'status' => 'sent',
            'payment_status' => 'paid', // POS sales are paid immediately
            'vat_applicable' => true,
            'vat_rate' => 0.1600,
            'subtotal' => $sale->total_amount - $sale->discount_amount,
            'vat_amount' => 0, // Will be calculated
            'total_amount' => $sale->payable_amount,
            'paid_amount' => $sale->payable_amount,
            'balance_due' => 0,
            'location_id' => $sale->location_id,
            'created_by' => $sale->user_id,
            'paid_date' => $sale->created_at->toDateString(),
            'payment_method' => $sale->payment_method,
        ]);

        // Add invoice items from sale items
        foreach ($sale->items as $saleItem) {
            $invoice->addItem([
                'description' => $saleItem->product->name,
                'quantity' => $saleItem->quantity,
                'unit' => $saleItem->product->unit->name ?? 'pcs',
                'unit_price' => $saleItem->unit_price,
                'revenue_account_id' => Account::where('subtype', 'sales_revenue')->first()?->id,
                'product_id' => $saleItem->product_id,
            ]);
        }

        $invoice->calculateTotals();
        
        return $invoice;
    }
}
