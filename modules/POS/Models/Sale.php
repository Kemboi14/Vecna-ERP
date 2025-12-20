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
        'user_id',
        'notes',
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
}
