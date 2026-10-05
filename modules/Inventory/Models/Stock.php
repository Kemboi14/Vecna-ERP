<?php

namespace Modules\Inventory\Models;

use App\Traits\BranchAware;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Quantity on hand of a product at a location. Changed only by InventoryService,
 * which also writes the matching StockMovement.
 */
class Stock extends Model
{
    use BranchAware;

    protected $fillable = ['product_id', 'location_id', 'branch_id', 'quantity'];

    protected $casts = ['quantity' => 'decimal:3'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
