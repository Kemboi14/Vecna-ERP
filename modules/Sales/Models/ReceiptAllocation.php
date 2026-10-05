<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Part of a receipt applied to an invoice. Never deleted: voiding marks it reversed.
 */
class ReceiptAllocation extends Model
{
    protected $fillable = ['receipt_id', 'invoice_id', 'amount', 'allocation_date'];

    protected $casts = [
        'amount' => 'decimal:2',
        'allocation_date' => 'date',
        'reversed_at' => 'datetime',
    ];

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class)->withTrashed();
    }

    public function isActive(): bool
    {
        return $this->reversed_at === null;
    }
}
