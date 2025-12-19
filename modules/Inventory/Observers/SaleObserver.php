<?php

namespace Modules\Inventory\Observers;

use Modules\Inventory\Models\StockMovement;
use Modules\POS\Models\Sale;
use Modules\POS\Models\SaleItem;

class SaleObserver
{
    public function created(Sale $sale): void
    {
        // Create stock movements for each sale item
        foreach ($sale->items as $item) {
            StockMovement::create([
                'product_id' => $item->product_id,
                'location_id' => $sale->location_id,
                'branch_id' => $sale->branch_id,
                'type' => 'sale',
                'quantity' => -$item->quantity, // Negative for outbound
                'reference_type' => Sale::class,
                'reference_id' => $sale->id,
                'description' => "POS Sale - Invoice #{$sale->invoice_no}",
                'user_id' => $sale->user_id,
            ]);
        }
    }
}
