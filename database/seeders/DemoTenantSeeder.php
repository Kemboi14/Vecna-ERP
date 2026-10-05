<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Modules\Core\Models\SubscriptionPlan;
use Modules\Core\Models\Tenant;
use Modules\Core\Services\Settings;
use Modules\Core\Services\TenantProvisioner;
use Modules\CRM\Models\Customer;
use Modules\CRM\Models\Lead;
use Modules\CRM\Models\Supplier;
use Modules\Finance\Models\Account;
use Modules\Finance\Models\ExpenseCategory;
use Modules\Finance\Services\ExpenseService;
use Modules\Finance\Services\PostingService;
use Modules\HR\Services\EmployeeService;
use Modules\HR\Services\PayrollService;
use Modules\Inventory\Models\Category;
use Modules\Inventory\Models\Location;
use Modules\Inventory\Models\Product;
use Modules\Inventory\Models\StockAdjustment;
use Modules\Inventory\Models\Unit;
use Modules\Inventory\Services\InventoryService;
use Modules\POS\Models\PosRegister;
use Modules\POS\Services\CheckoutService;
use Modules\POS\Services\ShiftService;
use Modules\Purchasing\Services\BillService;
use Modules\Purchasing\Services\GoodsReceiptService;
use Modules\Purchasing\Services\PurchaseOrderService;
use Modules\Purchasing\Services\SupplierPaymentService;
use Modules\Sales\Services\InvoiceService;
use Modules\Sales\Services\PaymentService;

/**
 * Demo workspace "demo" (owner@demo.test / password) with realistic, fully posted data.
 * Every figure is produced by the real services, so the books balance.
 *
 *   php artisan db:seed --class=DemoTenantSeeder
 */
class DemoTenantSeeder extends Seeder
{
    public function run(): void
    {
        if (Tenant::query()->whereKey('demo')->exists()) {
            $this->command?->warn('The demo workspace already exists. Delete it in /admin to recreate it.');

            return;
        }

        $tenant = app(TenantProvisioner::class)->provision([
            'name' => 'Duka Bora Supermarket',
            'slug' => 'demo',
            'owner_name' => 'Grace Wanjiku',
            'owner_email' => 'owner@demo.test',
            'owner_password' => 'password',
            'phone' => '0712345678',
            'plan_id' => SubscriptionPlan::query()->where('slug', 'enterprise')->value('id'),
            'status' => Tenant::STATUS_ACTIVE,
        ]);
        $tenant->activate(now()->addYear());

        $tenant->run(fn () => $this->seedWorkspace());

        $this->command?->info('Demo workspace ready: ' . $tenant->url('/app') . ' (owner@demo.test / password)');
    }

    protected function seedWorkspace(): void
    {
        $owner = User::query()->where('email', 'owner@demo.test')->firstOrFail();
        auth()->setUser($owner);

        app(Settings::class)->setMany([
            'company.legal_name' => 'Duka Bora Supermarket Limited',
            'company.kra_pin' => 'P051234567X',
            'company.address' => 'Moi Avenue, P.O. Box 12345-00100',
            'company.city' => 'Nairobi',
            'sales.payment_instructions' => "M-Pesa Paybill 123456, account: invoice number.\nBank: KCB Moi Avenue, A/C 1234567890.",
        ]);

        $main = Location::query()->where('code', 'MAIN')->firstOrFail();
        $main->update(['name' => 'Moi Avenue Branch', 'address' => 'Moi Avenue, Nairobi']);
        Location::create(['name' => 'Main Store Room', 'code' => 'MAIN-ST', 'type' => 'warehouse', 'parent_id' => $main->id]);
        Location::create(['name' => 'Westlands Branch', 'code' => 'WST', 'type' => 'branch', 'address' => 'Westlands, Nairobi']);

        $posting = app(PostingService::class);
        $posting->post(now()->startOfMonth(), "Owner's capital introduced", [
            ['account' => 'bank', 'debit' => 500000],
            ['account' => 'owner_capital', 'credit' => 500000],
        ]);
        $posting->post(now()->startOfMonth(), 'Float banked to M-Pesa and petty cash', [
            ['account' => 'mpesa', 'debit' => 20000],
            ['account' => 'petty_cash', 'debit' => 5000],
            ['account' => 'bank', 'credit' => 25000],
        ]);

        $products = $this->products();

        // Opening stock, posted through a stock adjustment.
        $adjustment = StockAdjustment::create([
            'number' => InventoryService::nextAdjustmentNumber(), 'location_id' => $main->id,
            'adjustment_date' => now()->startOfMonth(), 'reason' => 'opening_stock', 'created_by' => $owner->id,
        ]);
        foreach ($products as $sku => [$product, $openingQty, $cost]) {
            if ($openingQty > 0) {
                $adjustment->items()->create(['product_id' => $product->id, 'quantity' => $openingQty, 'unit_cost' => $cost]);
            }
        }
        app(InventoryService::class)->postAdjustment($adjustment);

        [$bidco, $kapa] = [
            Supplier::create(['name' => 'Bidco Africa Ltd', 'kra_pin' => 'P000611231K', 'phone' => '0709000000', 'payment_terms_days' => 30, 'bank_name' => 'Equity Bank']),
            Supplier::create(['name' => 'Kapa Oil Refineries', 'kra_pin' => 'P000598712Q', 'phone' => '0720000000', 'payment_terms_days' => 14, 'mpesa_paybill' => '400200']),
        ];

        $customers = [
            Customer::create(['name' => 'Hotel Sunrise Ltd', 'kra_pin' => 'P051998877A', 'type' => 'business', 'contact_person' => 'Peter Otieno', 'phone' => '0733111222', 'credit_limit' => 200000, 'payment_terms_days' => 30, 'city' => 'Nairobi']),
            Customer::create(['name' => 'St. Mary School', 'type' => 'ngo', 'contact_person' => 'Sr. Agnes', 'phone' => '0722333444', 'credit_limit' => 150000, 'city' => 'Kiambu']),
            Customer::create(['name' => 'Kevin Mutua', 'type' => 'individual', 'phone' => '0711555666']),
        ];

        Lead::create(['name' => 'Jane Akinyi', 'company_name' => 'Akinyi Catering', 'phone' => '0799888777', 'source' => 'referral', 'status' => 'qualified', 'estimated_value' => 85000, 'next_follow_up' => today()->addDays(2)]);
        Lead::create(['name' => 'Brian Kiprop', 'phone' => '0788777666', 'source' => 'walk_in', 'status' => 'new', 'next_follow_up' => today()]);

        // Purchasing: PO -> GRN -> bill -> part payment.
        $orders = app(PurchaseOrderService::class);
        $po = $orders->approve($orders->save(
            ['supplier_id' => $bidco->id, 'location_id' => $main->id, 'order_date' => today()->subDays(6)->toDateString()],
            [
                ['product_id' => $products['OIL-1L'][0]->id, 'quantity' => 48, 'unit_cost' => 260],
                ['product_id' => $products['SOAP-800'][0]->id, 'quantity' => 60, 'unit_cost' => 155],
            ],
        ));
        $grns = app(GoodsReceiptService::class);
        $prefill = $grns->fromPurchaseOrder($po);
        $grn = $grns->receive($grns->save($prefill['data'], $prefill['lines']));

        $bills = app(BillService::class);
        $billData = $bills->fromGoodsReceived($grn);
        $bill = $bills->post($bills->save($billData['data'] + ['supplier_invoice_number' => 'BID-55871', 'supplier_invoice_date' => today()->subDays(5)->toDateString()], $billData['lines']));
        app(SupplierPaymentService::class)->pay($bidco, round((float) $bill->balance_due / 2, 2), 'bank', today()->toDateString(), [], null, 'EFT 88213');

        // Point of sale: a shift with a few sales, then cash-up.
        $register = PosRegister::create(['name' => 'Till 1', 'code' => 'T1', 'location_id' => $main->id]);
        $shift = app(ShiftService::class)->open($register, 3000);
        $checkout = app(CheckoutService::class);
        $baskets = [
            [[['product_id' => $products['FLOUR-2KG'][0]->id, 'quantity' => 2], ['product_id' => $products['SUGAR-1KG'][0]->id, 'quantity' => 1]], 'cash'],
            [[['product_id' => $products['OIL-1L'][0]->id, 'quantity' => 1], ['product_id' => $products['MILK-500'][0]->id, 'quantity' => 4]], 'mpesa'],
            [[['product_id' => $products['SOAP-800'][0]->id, 'quantity' => 2], ['product_id' => $products['BREAD-400'][0]->id, 'quantity' => 2]], 'cash'],
            [[['product_id' => $products['RICE-2KG'][0]->id, 'quantity' => 1], ['product_id' => $products['TEA-250'][0]->id, 'quantity' => 1]], 'card'],
        ];
        foreach ($baskets as $i => [$cart, $method]) {
            $total = (float) collect($checkout->priceLines($cart))->sum('total');
            $payment = ['method' => $method, 'amount' => $method === 'cash' ? ceil($total / 50) * 50 : $total];
            if ($method === 'mpesa') {
                $payment['reference'] = 'SJK' . strtoupper(Str::random(7));
                $payment['phone'] = '0712000' . str_pad((string) $i, 3, '0', STR_PAD_LEFT);
            }
            $checkout->complete($cart, [$payment], null, $shift, (string) Str::uuid());
        }
        $shiftService = app(ShiftService::class);
        $shiftService->close($shift->refresh(), $shiftService->expectedCash($shift->refresh()));

        // Invoicing: two credit customers, one already paid.
        $invoices = app(InvoiceService::class);
        $hotel = $invoices->issue($invoices->saveDraft(['customer_id' => $customers[0]->id, 'issue_date' => today()->subDays(3)->toDateString()], [
            ['product_id' => $products['OIL-1L'][0]->id, 'quantity' => 12],
            ['product_id' => $products['RICE-2KG'][0]->id, 'quantity' => 10],
            ['product_id' => $products['DELIVERY'][0]->id, 'quantity' => 1],
        ]));
        $school = $invoices->issue($invoices->saveDraft(['customer_id' => $customers[1]->id, 'issue_date' => today()->subDays(2)->toDateString()], [
            ['product_id' => $products['FLOUR-2KG'][0]->id, 'quantity' => 20],
            ['product_id' => $products['SUGAR-1KG'][0]->id, 'quantity' => 15],
        ]));
        app(PaymentService::class)->receive($customers[1], (float) $school->total, 'mpesa', today()->toDateString(), 'SJL' . strtoupper(Str::random(7)));
        app(PaymentService::class)->receive($customers[0], 5000, 'bank', today()->toDateString(), 'CHQ 000451');

        // An expense paid from petty cash.
        $category = ExpenseCategory::query()->where('slug', 'electricity-and-water')->first() ?? ExpenseCategory::query()->firstOrFail();
        $expenses = app(ExpenseService::class);
        $expenses->recordPaid($expenses->create([
            'expense_date' => today()->subDay(), 'expense_category_id' => $category->id, 'payee_name' => 'Kenya Power',
            'payee_kra_pin' => 'P000600144W', 'reference' => 'KPLC-0098812', 'description' => 'Electricity (prepaid tokens)',
            'tax_category' => 'standard', 'total_amount' => 4640, 'location_id' => $main->id,
        ]), Account::query()->where('system_key', 'petty_cash')->firstOrFail(), 'Token 4471-2290', 'cash');

        // HR: staff and last month's payroll, approved and paid.
        $hr = app(EmployeeService::class);
        $hireDate = now()->subYear()->startOfMonth()->toDateString();
        foreach ([
            ['first_name' => 'John', 'last_name' => 'Kamau', 'basic_salary' => 45000, 'kra_pin' => 'A001234567B'],
            ['first_name' => 'Mercy', 'last_name' => 'Njeri', 'basic_salary' => 32000, 'kra_pin' => 'A009876543C'],
            ['first_name' => 'Ali', 'last_name' => 'Hassan', 'basic_salary' => 22000, 'kra_pin' => 'A005554443D'],
        ] as $employee) {
            $hr->create($employee + ['hire_date' => $hireDate, 'branch_id' => $main->id]);
        }

        $payroll = app(PayrollService::class);
        $lastMonth = now()->subMonthNoOverflow();
        $run = $payroll->approve($payroll->createRun($lastMonth->format('Y-m'), $lastMonth->copy()->endOfMonth()->toDateString()));
        $payroll->markPaid($run, 'bank', $lastMonth->copy()->endOfMonth()->toDateString(), 'Bulk EFT');
    }

    /** @return array<string, array{0: Product, 1: float, 2: float}> sku => [product, opening qty, unit cost ex VAT] */
    protected function products(): array
    {
        $pc = Unit::query()->where('short_name', 'pc')->value('id');
        $kg = Unit::query()->where('short_name', 'kg')->value('id');
        $category = fn (string $name) => Category::firstOrCreate(['name' => $name])->id;

        $rows = [
            // sku, name, category, unit, selling price (VAT incl.), tax, opening qty, cost ex VAT, reorder level
            ['FLOUR-2KG', 'Jogoo Maize Flour 2kg', 'Flour & Grains', $pc, 230, 'zero_rated', 120, 175, 40],
            ['RICE-2KG', 'Pishori Rice 2kg', 'Flour & Grains', $pc, 420, 'zero_rated', 60, 330, 20],
            ['SUGAR-1KG', 'Mumias Sugar 1kg', 'Flour & Grains', $pc, 210, 'standard', 100, 150, 30],
            ['OIL-1L', 'Fresh Fri Cooking Oil 1L', 'Cooking Oil', $pc, 380, 'standard', 30, 255, 24],
            ['MILK-500', 'Brookside Milk 500ml', 'Dairy', $pc, 65, 'exempt', 80, 48, 30],
            ['BREAD-400', 'Supaloaf Bread 400g', 'Bakery', $pc, 70, 'zero_rated', 40, 52, 15],
            ['TEA-250', 'Ketepa Tea Leaves 250g', 'Beverages', $pc, 180, 'standard', 50, 118, 15],
            ['SOAP-800', 'Menengai Bar Soap 800g', 'Household', $pc, 240, 'standard', 20, 150, 30],
            ['SUKUMA', 'Sukuma Wiki (per kg)', 'Fresh Produce', $kg, 80, 'exempt', 25, 50, 5],
        ];

        $products = [];

        foreach ($rows as [$sku, $name, $cat, $unit, $price, $tax, $qty, $cost, $reorder]) {
            $products[$sku] = [Product::create([
                'name' => $name, 'sku' => $sku, 'category_id' => $category($cat), 'unit_id' => $unit,
                'selling_price' => $price, 'tax_category' => $tax, 'reorder_level' => $reorder, 'reorder_quantity' => $reorder * 2,
            ]), $qty, $cost];
        }

        $products['DELIVERY'] = [Product::create([
            'name' => 'Delivery within Nairobi', 'sku' => 'DELIVERY', 'type' => Product::TYPE_SERVICE,
            'selling_price' => 1160, 'tax_category' => 'standard', 'category_id' => $category('Services'),
        ]), 0, 0];

        return $products;
    }
}
