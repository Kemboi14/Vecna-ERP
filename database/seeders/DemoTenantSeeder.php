<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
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
        // --- Demo tenant (central) --------------------------------------
        // Creating a Tenant provisions a tenant database via the
        // TenantCreated job pipeline (CreateDatabase -> MigrateDatabase ->
        // SeedDatabase). Guard so re-running the seeder is idempotent.
        $tenant = Tenant::find('demo');

        if (! $tenant) {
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

            $tenant->domains()->firstOrCreate(['domain' => 'demo.vecna.test']);
        }

        // --- Tenant owner login (central users table) -------------------
        $owner = User::updateOrCreate(
            ['email' => 'owner@demo.test'],
            [
                'name' => 'Demo Owner',
                'password' => Hash::make('password'),
            ]
        );

        if (! $owner->hasRole('tenant-owner')) {
            $owner->assignRole('tenant-owner');
        }

        // --- Demo business data (central) -------------------------------
        // Seeded in the central database because the tenant app panel runs
        // with tenancy middleware disabled for local/demo use, so it reads
        // from the central connection. Idempotent via firstOrCreate.
        $this->seedInventory();
    }

    private function seedInventory(): void
    {
        $categories = [
            ['name' => 'Electronics', 'description' => 'Electronic devices and accessories'],
            ['name' => 'Food & Beverages', 'description' => 'Food items and drinks'],
            ['name' => 'Office Supplies', 'description' => 'Office equipment and supplies'],
            ['name' => 'Clothing', 'description' => 'Apparel and accessories'],
        ];

        foreach ($categories as $category) {
            Category::firstOrCreate(
                ['name' => $category['name']],
                $category + ['slug' => Str::slug($category['name'])],
            );
        }

        $units = [
            ['name' => 'Pieces', 'short_name' => 'pcs'],
            ['name' => 'Kilograms', 'short_name' => 'kg'],
            ['name' => 'Liters', 'short_name' => 'L'],
            ['name' => 'Boxes', 'short_name' => 'box'],
        ];

        foreach ($units as $unit) {
            Unit::firstOrCreate(['short_name' => $unit['short_name']], $unit);
        }

        $shopLocation = Location::firstOrCreate(
            ['name' => 'Main Shop'],
            [
                'slug' => 'main-shop',
                'type' => 'shop',
                'address' => '123 Main Street, Nairobi',
                'is_active' => true,
            ]
        );

        $warehouseLocation = Location::firstOrCreate(
            ['name' => 'Warehouse'],
            [
                'slug' => 'warehouse',
                'type' => 'warehouse',
                'address' => '456 Industrial Area, Nairobi',
                'is_active' => true,
            ]
        );

        $electronicsCategory = Category::where('name', 'Electronics')->first();
        $foodCategory = Category::where('name', 'Food & Beverages')->first();
        $piecesUnit = Unit::where('short_name', 'pcs')->first();
        $kgUnit = Unit::where('short_name', 'kg')->first();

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
            $productData['slug'] = Str::slug($productData['name']);
            $product = Product::firstOrCreate(['sku' => $productData['sku']], $productData);

            foreach ([$shopLocation, $warehouseLocation] as $location) {
                Stock::firstOrCreate(
                    ['product_id' => $product->id, 'location_id' => $location->id],
                    ['quantity' => rand(20, 100)],
                );
            }
        }
    }
}
