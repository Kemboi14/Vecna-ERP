<?php

namespace Modules\Inventory\Observers;

use Modules\Inventory\Models\Stock;
use Modules\Inventory\Models\StockMovement;
use Modules\Purchasing\Models\GoodsReceived;
use Modules\Purchasing\Models\GoodsReceivedItem;

class GoodsReceivedObserver
{
    public function created(GoodsReceived $goodsReceived): void
    {
        // Update stock levels for each received item
        foreach ($goodsReceived->items as $item) {
            // Find or create stock record
            $stock = Stock::firstOrCreate([
                'product_id' => $item->product_id,
                'location_id' => $goodsReceived->location_id,
            ], [
                'quantity' => 0,
            ]);

            // Increase stock quantity
            $stock->increment('quantity', $item->quantity_received);

            // Create stock movement record
            StockMovement::create([
                'product_id' => $item->product_id,
                'location_id' => $goodsReceived->location_id,
                'branch_id' => $goodsReceived->branch_id,
                'type' => 'purchase',
                'quantity' => $item->quantity_received, // Positive for inbound
                'reference_type' => GoodsReceived::class,
                'reference_id' => $goodsReceived->id,
                'description' => "Goods Received - PO #{$goodsReceived->purchase_order->number}",
                'user_id' => $goodsReceived->user_id,
            ]);
        }
    }
}
