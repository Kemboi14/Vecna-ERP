<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Models\Tenant;
use App\Models\User;
use Modules\Inventory\Models\Category;
use Modules\Inventory\Models\Unit;
use Modules\Inventory\Models\Product;
use Modules\Inventory\Models\Location;
use Modules\Inventory\Models\Stock;

class DemoTenantSeeder extends Seeder
{
    public function run(): void
    {
        // Create demo tenant
        $tenant = Tenant::create([
            'id' => 'demo',
            'name' => 'Demo Business Ltd',
            'plan_id' => 2, // Pro plan
            'is_active' => true,
            'subscription_status' => 'active',
            'data' => [
                'email' => 'owner@demo.test',
                'phone' => '+254 700 000000',
                'address' => '123 Demo Street, Nairobi, Kenya',
            ],
        ]);

        // Create domain for tenant
        $tenant->domains()->create(['domain' => 'demo.vecna.test']);

        // Create tenant owner
        $user = User::create([
            'name' => 'Demo Owner',
            'email' => 'owner@demo.test',
            'password' => bcrypt('password'),
        ]);

        // Assign owner role
        $user->assignRole('tenant-owner');

        // Switch to tenant context
        tenancy()->initialize($tenant);

        // Create inventory categories
        $categories = [
            ['name' => 'Electronics', 'description' => 'Electronic devices and accessories'],
            ['name' => 'Food & Beverages', 'description' => 'Food items and drinks'],
            ['name' => 'Office Supplies', 'description' => 'Office equipment and supplies'],
            ['name' => 'Clothing', 'description' => 'Apparel and accessories'],
        ];

        foreach ($categories as $category) {
            Category::create($category);
        }

        // Create units
        $units = [
            ['name' => 'Pieces', 'code' => 'pcs'],
            ['name' => 'Kilograms', 'code' => 'kg'],
            ['name' => 'Liters', 'code' => 'L'],
            ['name' => 'Boxes', 'code' => 'box'],
        ];

        foreach ($units as $unit) {
            Unit::create($unit);
        }

        // Create locations
        $shopLocation = Location::create([
            'name' => 'Main Shop',
            'type' => 'shop',
            'address' => '123 Main Street, Nairobi',
            'is_active' => true,
        ]);

        $warehouseLocation = Location::create([
            'name' => 'Warehouse',
            'type' => 'warehouse',
            'address' => '456 Industrial Area, Nairobi',
            'is_active' => true,
        ]);

        // Create demo products
        $electronicsCategory = Category::where('name', 'Electronics')->first();
        $foodCategory = Category::where('name', 'Food & Beverages')->first();
        $piecesUnit = Unit::where('code', 'pcs')->first();
        $kgUnit = Unit::where('code', 'kg')->first();

        $products = [
            [
                'name' => 'Laptop Computer',
                'sku' => 'LAP-001',
                'barcode' => '1234567890123',
                'description' => 'High-performance laptop computer',
                'category_id' => $electronicsCategory->id,
                'unit_id' => $piecesUnit->id,
                'purchase_price' => 45000.00,
                'selling_price' => 55000.00,
                'alert_quantity' => 5,
                'is_active' => true,
            ],
            [
                'name' => 'Smartphone',
                'sku' => 'PHN-001',
                'barcode' => '1234567890124',
                'description' => 'Latest smartphone model',
                'category_id' => $electronicsCategory->id,
                'unit_id' => $piecesUnit->id,
                'purchase_price' => 25000.00,
                'selling_price' => 30000.00,
                'alert_quantity' => 10,
                'is_active' => true,
            ],
            [
                'name' => 'Rice - Premium',
                'sku' => 'RCE-001',
                'barcode' => '1234567890125',
                'description' => 'Premium quality rice',
                'category_id' => $foodCategory->id,
                'unit_id' => $kgUnit->id,
                'purchase_price' => 150.00,
                'selling_price' => 200.00,
                'alert_quantity' => 50,
                'is_active' => true,
            ],
            [
                'name' => 'Sugar',
                'sku' => 'SGR-001',
                'barcode' => '1234567890126',
                'description' => 'Refined sugar',
                'category_id' => $foodCategory->id,
                'unit_id' => $kgUnit->id,
                'purchase_price' => 80.00,
                'selling_price' => 100.00,
                'alert_quantity' => 100,
                'is_active' => true,
            ],
        ];

        foreach ($products as $productData) {
            $product = Product::create($productData);

            // Create initial stock
            Stock::create([
                'product_id' => $product->id,
                'location_id' => $shopLocation->id,
                'quantity' => rand(20, 100),
            ]);

            Stock::create([
                'product_id' => $product->id,
                'location_id' => $warehouseLocation->id,
                'quantity' => rand(50, 200),
            ]);
        }

        // End tenant context
        tenancy()->end();
    }
}
