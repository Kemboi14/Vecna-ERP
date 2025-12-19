<?php

namespace Modules\Inventory\Observers;

use Modules\Inventory\Models\Stock;
use Modules\Inventory\Models\StockMovement;

class StockObserver
{
    /**
     * Handle the Stock "created" event.
     */
    public function created(Stock $stock): void
    {
        if ($stock->quantity != 0) {
            StockMovement::create([
                'product_id' => $stock->product_id,
                'location_id' => $stock->location_id,
                'quantity' => $stock->quantity,
                'type' => 'adjustment',
                'notes' => 'Initial stock entry',
                'user_id' => auth()->id(),
            ]);
        }
    }

    /**
     * Handle the Stock "updated" event.
     */
    public function updated(Stock $stock): void
    {
        if ($stock->isDirty('quantity')) {
            $oldQuantity = $stock->getOriginal('quantity');
            $newQuantity = $stock->quantity;
            $diff = $newQuantity - $oldQuantity;

            if ($diff != 0) {
                StockMovement::create([
                    'product_id' => $stock->product_id,
                    'location_id' => $stock->location_id,
                    'quantity' => $diff,
                    'type' => 'adjustment', // Can be refined by context later
                    'notes' => 'Stock updated',
                    'user_id' => auth()->id(),
                ]);
            }
        }
    }
}
