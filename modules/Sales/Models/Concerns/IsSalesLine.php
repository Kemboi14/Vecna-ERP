<?php

namespace Modules\Sales\Models\Concerns;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Inventory\Models\Product;

/**
 * Shared behaviour of document lines.
 */
trait IsSalesLine
{
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** Stock lines move inventory; free-text lines and service products do not. */
    public function isStockLine(): bool
    {
        return $this->product_id !== null && $this->product?->isStockItem();
    }

    /** @return array<string, mixed> line in the format accepted by the sales services */
    public function toLineInput(): array
    {
        return [
            'product_id' => $this->product_id,
            'description' => $this->description,
            'quantity' => (float) $this->quantity,
            'unit_price' => (float) $this->unit_price,
            'discount_percent' => (float) $this->discount_percent,
            'tax_category' => $this->tax_category,
        ];
    }
}
