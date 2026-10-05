<?php

namespace Modules\Inventory\Services;

use Illuminate\Support\Collection;
use Modules\Inventory\Models\Product;

class StockAlertService
{
    /** Active stock items at or below their reorder level, with on-hand and suggested order quantities. */
    public function lowStock(int $limit = 50): Collection
    {
        return Product::query()->active()->lowStock()
            ->withSum('stocks as on_hand', 'quantity')
            ->orderBy('name')
            ->limit($limit)
            ->get()
            ->map(fn (Product $product) => [
                'product' => $product,
                'on_hand' => (float) $product->on_hand,
                'reorder_level' => (float) $product->reorder_level,
                'suggested_order' => max((float) $product->reorder_quantity, (float) $product->reorder_level - (float) $product->on_hand),
            ]);
    }

    public function outOfStockCount(): int
    {
        return Product::query()->active()->stockItems()
            ->whereRaw('(select coalesce(sum(quantity), 0) from stocks where stocks.product_id = products.id) <= 0')
            ->count();
    }
}
