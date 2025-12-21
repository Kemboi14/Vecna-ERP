<?php

namespace Modules\POS\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Inventory\Models\Location;

use App\Traits\BranchAware;


class Sale extends Model
{
    use BranchAware, \Illuminate\Database\Eloquent\Factories\HasFactory;

    protected static function newFactory()
    {
        return \Database\Factories\Modules\POS\SaleFactory::new();
    }

    protected $fillable = [
        'invoice_no',
        'location_id',
        'branch_id',
        'customer_id',
        'total_amount',
        'discount_amount',
        'tax_amount',
        'payable_amount',
        'payment_status',
        'payment_method',
        'sale_type',
        'refund_for_sale_id',
        'refund_reason',
        'shift_id',
        'user_id',
        'notes',
    ];

    protected $casts = [
        'total_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'payable_amount' => 'decimal:2',
    ];

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(\Modules\CRM\Models\Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SalePayment::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(PosShift::class, 'shift_id');
    }

    public function refundForSale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'refund_for_sale_id');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Sale::class, 'refund_for_sale_id');
    }

    public function isRefund(): bool
    {
        return $this->sale_type === 'refund';
    }

    public function isPaid(): bool
    {
        return $this->payment_status === 'paid';
    }
}
