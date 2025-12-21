<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaasPayment extends Model
{
    protected $fillable = [
        'saas_invoice_id',
        'tenant_id',
        'amount',
        'payment_method',
        'transaction_reference',
        'mpesa_receipt_number',
        'phone_number',
        'status',
        'payment_date',
        'notes',
        'metadata',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'payment_date' => 'datetime',
        'metadata' => 'array',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SaasInvoice::class, 'saas_invoice_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function markAsCompleted(): void
    {
        $this->update([
            'status' => 'completed',
            'payment_date' => $this->payment_date ?? now(),
        ]);

        // Update invoice
        $invoice = $this->invoice;
        $invoice->amount_paid += $this->amount;
        
        if ($invoice->amount_paid >= $invoice->amount) {
            $invoice->markAsPaid();
        }
        
        $invoice->save();
    }
}
