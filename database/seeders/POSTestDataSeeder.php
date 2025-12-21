<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Inventory\Models\Product;
use Modules\Inventory\Models\Category;
use Modules\Inventory\Models\Unit;
use Modules\Inventory\Models\Location;
use Modules\Inventory\Models\Stock;
use Modules\CRM\Models\Customer;

class POSTestDataSeeder extends Seeder
{
    public function run(): void
    {
        // Create categories
        $categories = [
            ['name' => 'Electronics', 'slug' => 'electronics', 'description' => 'Electronic items'],
            ['name' => 'Beverages', 'slug' => 'beverages', 'description' => 'Drinks and beverages'],
            ['name' => 'Snacks', 'slug' => 'snacks', 'description' => 'Snacks and confectionery'],
            ['name' => 'Personal Care', 'slug' => 'personal-care', 'description' => 'Personal care products'],
            ['name' => 'Household', 'slug' => 'household', 'description' => 'Household items'],
        ];

        foreach ($categories as $cat) {
            Category::firstOrCreate(['slug' => $cat['slug']], $cat);
        }

        // Create units
        $units = [
            ['name' => 'Piece', 'short_name' => 'pcs'],
            ['name' => 'Box', 'short_name' => 'box'],
            ['name' => 'Liter', 'short_name' => 'L'],
            ['name' => 'Kilogram', 'short_name' => 'kg'],
        ];

        foreach ($units as $unit) {
            Unit::firstOrCreate(['short_name' => $unit['short_name']], $unit);
        }

        // Create locations
        $locations = [
            ['name' => 'Main Shop', 'slug' => 'main-shop', 'type' => 'shop', 'is_active' => true],
            ['name' => 'Warehouse', 'slug' => 'warehouse', 'type' => 'warehouse', 'is_active' => true],
        ];

        foreach ($locations as $loc) {
            Location::firstOrCreate(['slug' => $loc['slug']], $loc);
        }

        // Create test products
        $products = [
            ['name' => 'Coca Cola 500ml', 'sku' => 'BEV001', 'barcode' => '1234567890001', 'category' => 'Beverages', 'unit' => 'pcs', 'purchase_price' => 35, 'selling_price' => 50, 'stock' => 100],
            ['name' => 'Sprite 500ml', 'sku' => 'BEV002', 'barcode' => '1234567890002', 'category' => 'Beverages', 'unit' => 'pcs', 'purchase_price' => 35, 'selling_price' => 50, 'stock' => 80],
            ['name' => 'Tusker Lager 500ml', 'sku' => 'BEV003', 'barcode' => '1234567890003', 'category' => 'Beverages', 'unit' => 'pcs', 'purchase_price' => 120, 'selling_price' => 180, 'stock' => 50],
            ['name' => 'Water 1L', 'sku' => 'BEV004', 'barcode' => '1234567890004', 'category' => 'Beverages', 'unit' => 'pcs', 'purchase_price' => 25, 'selling_price' => 40, 'stock' => 200],
            
            ['name' => 'Pringles Original', 'sku' => 'SNK001', 'barcode' => '1234567890011', 'category' => 'Snacks', 'unit' => 'pcs', 'purchase_price' => 180, 'selling_price' => 250, 'stock' => 40],
            ['name' => 'Chocolate Bar', 'sku' => 'SNK002', 'barcode' => '1234567890012', 'category' => 'Snacks', 'unit' => 'pcs', 'purchase_price' => 50, 'selling_price' => 80, 'stock' => 150],
            ['name' => 'Biscuits Pack', 'sku' => 'SNK003', 'barcode' => '1234567890013', 'category' => 'Snacks', 'unit' => 'pcs', 'purchase_price' => 60, 'selling_price' => 100, 'stock' => 120],
            
            ['name' => 'USB Cable Type-C', 'sku' => 'ELC001', 'barcode' => '1234567890021', 'category' => 'Electronics', 'unit' => 'pcs', 'purchase_price' => 200, 'selling_price' => 350, 'stock' => 30],
            ['name' => 'Phone Charger 2A', 'sku' => 'ELC002', 'barcode' => '1234567890022', 'category' => 'Electronics', 'unit' => 'pcs', 'purchase_price' => 300, 'selling_price' => 500, 'stock' => 25],
            ['name' => 'Power Bank 10000mAh', 'sku' => 'ELC003', 'barcode' => '1234567890023', 'category' => 'Electronics', 'unit' => 'pcs', 'purchase_price' => 800, 'selling_price' => 1200, 'stock' => 15],
            
            ['name' => 'Soap Bar', 'sku' => 'PER001', 'barcode' => '1234567890031', 'category' => 'Personal Care', 'unit' => 'pcs', 'purchase_price' => 40, 'selling_price' => 70, 'stock' => 100],
            ['name' => 'Toothpaste', 'sku' => 'PER002', 'barcode' => '1234567890032', 'category' => 'Personal Care', 'unit' => 'pcs', 'purchase_price' => 80, 'selling_price' => 120, 'stock' => 80],
            ['name' => 'Shampoo 200ml', 'sku' => 'PER003', 'barcode' => '1234567890033', 'category' => 'Personal Care', 'unit' => 'pcs', 'purchase_price' => 150, 'selling_price' => 220, 'stock' => 60],
            
            ['name' => 'Tissue Paper Roll', 'sku' => 'HOU001', 'barcode' => '1234567890041', 'category' => 'Household', 'unit' => 'pcs', 'purchase_price' => 80, 'selling_price' => 120, 'stock' => 90],
            ['name' => 'Dish Soap 500ml', 'sku' => 'HOU002', 'barcode' => '1234567890042', 'category' => 'Household', 'unit' => 'pcs', 'purchase_price' => 100, 'selling_price' => 150, 'stock' => 70],
        ];

        $mainShop = Location::where('name', 'Main Shop')->first();
        $pcsUnit = Unit::where('short_name', 'pcs')->first();

        foreach ($products as $productData) {
            $category = Category::where('slug', strtolower(str_replace(' ', '-', $productData['category'])))->first();
            if (!$category) {
                $category = Category::first(); // Fallback to first category
            }
            
            $unit = Unit::where('short_name', $productData['unit'])->first();
            if (!$unit) {
                $unit = $pcsUnit; // Fallback to pieces
            }

            $product = Product::firstOrCreate(
                ['sku' => $productData['sku']],
                [
                    'name' => $productData['name'],
                    'slug' => \Illuminate\Support\Str::slug($productData['name']),
                    'barcode' => $productData['barcode'],
                    'category_id' => $category->id,
                    'unit_id' => $unit->id,
                    'purchase_price' => $productData['purchase_price'],
                    'selling_price' => $productData['selling_price'],
                    'alert_quantity' => 10,
                    'is_active' => true,
                ]
            );

            // Create stock for main shop
            Stock::firstOrCreate(
                [
                    'product_id' => $product->id,
                    'location_id' => $mainShop->id,
                ],
                [
                    'quantity' => $productData['stock'],
                ]
            );
        }

        // Create some test customers with different categories
        $customers = [
            [
                'company_name' => 'John Doe',
                'contact_person' => 'John Doe',
                'email' => 'john@example.com',
                'phone' => '+254700000001',
                'customer_code' => 'CUST001',
                'customer_category' => 'retail',
                'loyalty_points' => 100,
                'lifetime_points' => 5000,
                'loyalty_tier' => 'bronze',
                'tier_discount_percentage' => 0,
            ],
            [
                'company_name' => 'Jane Smith',
                'contact_person' => 'Jane Smith',
                'email' => 'jane@example.com',
                'phone' => '+254700000002',
                'customer_code' => 'CUST002',
                'customer_category' => 'retail',
                'loyalty_points' => 500,
                'lifetime_points' => 15000,
                'loyalty_tier' => 'silver',
                'tier_discount_percentage' => 2,
            ],
            [
                'company_name' => 'ABC Pharmacy',
                'contact_person' => 'Bob Johnson',
                'email' => 'bob@example.com',
                'phone' => '+254700000003',
                'customer_code' => 'CUST003',
                'customer_category' => 'wholesale',
                'subscription_plan' => 'bronze',
                'subscription_status' => 'active',
                'subscription_amount' => 1000,
                'subscription_frequency' => 'monthly',
                'subscription_start_date' => now(),
                'subscription_end_date' => now()->addMonth(),
                'next_payment_due' => now()->addMonth(),
            ],
            [
                'company_name' => 'XYZ Vet Supply',
                'contact_person' => 'Alice Brown',
                'email' => 'alice@xyzvet.com',
                'phone' => '+254700000004',
                'customer_code' => 'CUST004',
                'customer_category' => 'b2b',
                'subscription_plan' => 'silver',
                'subscription_status' => 'active',
                'subscription_amount' => 3000,
                'subscription_frequency' => 'monthly',
                'subscription_start_date' => now(),
                'subscription_end_date' => now()->addMonth(),
                'next_payment_due' => now()->addMonth(),
            ],
            [
                'company_name' => 'Sarah Gold',
                'contact_person' => 'Sarah Gold',
                'email' => 'sarah@example.com',
                'phone' => '+254700000005',
                'customer_code' => 'CUST005',
                'customer_category' => 'retail',
                'loyalty_points' => 2000,
                'lifetime_points' => 60000,
                'loyalty_tier' => 'gold',
                'tier_discount_percentage' => 5,
            ],
        ];

        foreach ($customers as $customerData) {
            Customer::firstOrCreate(
                ['email' => $customerData['email']],
                array_merge($customerData, [
                    'status' => 'active',
                    'customer_type' => $customerData['customer_category'] === 'retail' ? 'individual' : 'business',
                ])
            );
        }

        $this->command->info('POS test data seeded successfully!');
        $this->command->info('Created: ' . Product::count() . ' products');
        $this->command->info('Created: ' . Stock::count() . ' stock records');
        $this->command->info('Created: ' . Customer::count() . ' customers (3 retail with loyalty, 2 wholesale/b2b with subscriptions)');
    }
}
