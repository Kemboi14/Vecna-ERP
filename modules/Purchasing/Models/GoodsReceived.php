<?php

namespace Modules\Purchasing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class GoodsReceived extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'number',
        'purchase_order_id',
        'supplier_name',
        'received_date',
        'received_by',
        'notes',
        'metadata',
    ];

    protected $casts = [
        'received_date' => 'datetime',
        'metadata' => 'array',
    ];

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(GoodsReceivedItem::class);
    }

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }
}
