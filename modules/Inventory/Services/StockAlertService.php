<?php

namespace Modules\Inventory\Services;

use Modules\Inventory\Models\Product;
use Modules\Inventory\Models\Stock;
use Illuminate\Support\Collection;

class StockAlertService
{
    public function getLowStockProducts(): Collection
    {
        return Product::with(['stocks.location'])
            ->whereHas('stocks', function ($query) {
                $query->where('quantity', '<=', \DB::raw('products.alert_quantity'));
            })
            ->where('alert_quantity', '>', 0)
            ->get()
            ->map(function ($product) {
                $lowStockLocations = $product->stocks->filter(function ($stock) {
                    return $stock->quantity <= $product->alert_quantity;
                });

                return [
                    'product' => $product,
                    'low_stock_locations' => $lowStockLocations,
                ];
            });
    }

    public function getOutOfStockProducts(): Collection
    {
        return Product::with(['stocks.location'])
            ->whereHas('stocks', function ($query) {
                $query->where('quantity', '<=', 0);
            })
            ->get()
            ->map(function ($product) {
                $outOfStockLocations = $product->stocks->filter(function ($stock) {
                    return $stock->quantity <= 0;
                });

                return [
                    'product' => $product,
                    'out_of_stock_locations' => $outOfStockLocations,
                ];
            });
    }

    public function checkProductStockLevel(Product $product, int $locationId): array
    {
        $stock = Stock::where('product_id', $product->id)
            ->where('location_id', $locationId)
            ->first();

        if (!$stock) {
            return ['status' => 'no_stock', 'message' => 'No stock record found'];
        }

        if ($stock->quantity <= 0) {
            return ['status' => 'out_of_stock', 'message' => 'Out of stock'];
        }

        if ($stock->quantity <= $product->alert_quantity) {
            return [
                'status' => 'low_stock', 
                'message' => "Low stock: {$stock->quantity} remaining (alert at {$product->alert_quantity})"
            ];
        }

        return ['status' => 'sufficient', 'message' => 'Stock level sufficient'];
    }
}
