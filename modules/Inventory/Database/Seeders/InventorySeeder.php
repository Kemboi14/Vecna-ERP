<?php

namespace Modules\Inventory\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Inventory\Models\Category;
use Modules\Inventory\Models\Unit;
use Modules\Inventory\Models\Product;
use Modules\Inventory\Models\Location;
use Modules\Inventory\Models\Stock;

class InventorySeeder extends Seeder
{
    public function run(): void
    {
        $this->seedCategories();
        $this->seedUnits();
        $this->seedLocations();
        $this->seedProducts();
        $this->seedStock();
    }

    protected function seedCategories(): void
    {
        $categories = [
            ['name' => 'Beverages', 'slug' => 'beverages'],
            ['name' => 'Dairy', 'slug' => 'dairy'],
            ['name' => 'Snacks', 'slug' => 'snacks'],
            ['name' => 'Cleaning Supplies', 'slug' => 'cleaning-supplies'],
        ];

        foreach ($categories as $cat) {
            Category::firstOrCreate(['slug' => $cat['slug']], $cat);
        }
    }

    protected function seedUnits(): void
    {
        $units = [
            ['name' => 'Pieces', 'slug' => 'pieces'],
            ['name' => 'Liters', 'slug' => 'liters'],
            ['name' => 'Kilograms', 'slug' => 'kilograms'],
            ['name' => 'Boxes', 'slug' => 'boxes'],
        ];

        foreach ($units as $unit) {
            Unit::firstOrCreate(['slug' => $unit['slug']], $unit);
        }
    }

    protected function seedLocations(): void
    {
        $locations = [
            ['name' => 'Main Store', 'slug' => 'main-store', 'type' => 'store'],
            ['name' => 'Warehouse', 'slug' => 'warehouse', 'type' => 'warehouse'],
            ['name' => 'Shop Floor', 'slug' => 'shop-floor', 'type' => 'branch'],
        ];

        foreach ($locations as $loc) {
            Location::firstOrCreate(['slug' => $loc['slug']], $loc);
        }
    }

    protected function seedProducts(): void
    {
        $beverages = Category::where('slug', 'beverages')->first();
        $dairy = Category::where('slug', 'dairy')->first();
        $pieces = Unit::where('slug', 'pieces')->first();
        $liters = Unit::where('slug', 'liters')->first();

        Product::firstOrCreate(['sku' => 'SKU001'], [
            'name' => 'Soda 500ml',
            'slug' => 'soda-500ml',
            'sku' => 'SKU001',
            'description' => 'Carbonated soft drink 500ml bottle',
            'category_id' => $beverages->id,
            'unit_id' => $pieces->id,
            'purchase_price' => 45.00,
            'selling_price' => 60.00,
            'alert_quantity' => 10,
        ]);

        Product::firstOrCreate(['sku' => 'SKU002'], [
            'name' => 'Fresh Milk 1L',
            'slug' => 'fresh-milk-1l',
            'sku' => 'SKU002',
            'description' => 'Pasteurized milk 1 liter',
            'category_id' => $dairy->id,
            'unit_id' => $liters->id,
            'purchase_price' => 85.00,
            'selling_price' => 110.00,
            'alert_quantity' => 5,
        ]);
    }

    protected function seedStock(): void
    {
        $mainStore = Location::where('slug', 'main-store')->first();
        $warehouse = Location::where('slug', 'warehouse')->first();

        $soda = Product::where('sku', 'SKU001')->first();
        $milk = Product::where('sku', 'SKU002')->first();

        Stock::updateOrCreate(['product_id' => $soda->id, 'location_id' => $mainStore->id], [
            'quantity' => 120,
            'cost_price' => $soda->purchase_price,
        ]);

        Stock::updateOrCreate(['product_id' => $milk->id, 'location_id' => $mainStore->id], [
            'quantity' => 30,
            'cost_price' => $milk->purchase_price,
        ]);

        Stock::updateOrCreate(['product_id' => $soda->id, 'location_id' => $warehouse->id], [
            'quantity' => 500,
            'cost_price' => $soda->purchase_price,
        ]);
    }
}
