<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Receipt extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'number',
        'invoice_id',
        'customer_name',
        'customer_email',
        'customer_phone',
        'payment_method',
        'amount',
        'received_at',
        'notes',
        'metadata',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'received_at' => 'datetime',
        'metadata' => 'array',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function scopeCash($query)
    {
        return $query->where('payment_method', 'cash');
    }

    public function scopeMpesa($query)
    {
        return $query->where('payment_method', 'mpesa');
    }

    public function scopeBank($query)
    {
        return $query->where('payment_method', 'bank');
    }
}
