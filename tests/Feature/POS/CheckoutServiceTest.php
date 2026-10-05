<?php

namespace Tests\Feature\POS;

use App\Models\User;
use Illuminate\Support\Str;
use Modules\Finance\Models\MpesaTransaction;
use Modules\Finance\Models\VatTransaction;
use Modules\Inventory\Exceptions\InsufficientStockException;
use Modules\Inventory\Models\Product;
use Modules\POS\Exceptions\PosException;
use Modules\POS\Models\PosShift;
use Modules\POS\Models\Sale;
use Modules\POS\Services\CheckoutService;
use Modules\POS\Services\ShiftService;

class CheckoutServiceTest extends PosTestCase
{
    protected Product $oil;

    protected Product $flour;

    protected Product $delivery;

    protected function shop(): PosShift
    {
        $shift = $this->setUpShop();
        $this->oil = $this->stockedProduct(['name' => 'Cooking Oil 1L', 'sku' => 'oil-1l', 'selling_price' => 580, 'tax_category' => 'standard'], 20, 400);
        $this->flour = $this->stockedProduct(['name' => 'Maize Flour 2kg', 'sku' => 'mf-2kg', 'selling_price' => 230, 'tax_category' => 'zero_rated'], 20, 150);
        $this->delivery = Product::create(['name' => 'Delivery', 'sku' => 'delivery', 'type' => 'service', 'selling_price' => 200, 'tax_category' => 'exempt']);

        return $shift;
    }

    protected function cart(): array
    {
        return [
            ['product_id' => $this->oil->id, 'quantity' => 2],
            ['product_id' => $this->flour->id, 'quantity' => 3],
            ['product_id' => $this->delivery->id, 'quantity' => 1],
        ];
    }

    public function test_mixed_vat_sale_with_split_cash_and_mpesa_posts_ledger_vat_and_stock(): void
    {
        $shift = $this->shop();

        $sale = app(CheckoutService::class)->complete($this->cart(), [
            ['method' => 'mpesa', 'amount' => 1500, 'reference' => 'sgr7ab12cd', 'phone' => '0712345678'],
            ['method' => 'cash', 'amount' => 600],
        ], null, $shift, (string) Str::uuid());

        $this->assertStringStartsWith('POS-', $sale->number);
        $this->assertSame(Sale::STATUS_COMPLETED, $sale->status);
        $this->assertEqualsWithDelta(2050.0, (float) $sale->total, 0.001);
        $this->assertEqualsWithDelta(1890.0, (float) $sale->subtotal, 0.001);
        $this->assertEqualsWithDelta(160.0, (float) $sale->vat_total, 0.001);
        $this->assertEqualsWithDelta(2100.0, (float) $sale->amount_tendered, 0.001);
        $this->assertEqualsWithDelta(50.0, (float) $sale->change_due, 0.001);
        $this->assertEqualsWithDelta(1250.0, (float) $sale->cost_total, 0.001);
        $this->assertNotNull($sale->journal_entry_id);

        // Ledger
        $this->assertEqualsWithDelta(550.0, $this->balance('cash_on_hand'), 0.001);
        $this->assertEqualsWithDelta(1500.0, $this->balance('mpesa'), 0.001);
        $this->assertEqualsWithDelta(1690.0, $this->balance('sales_revenue'), 0.001);
        $this->assertEqualsWithDelta(200.0, $this->balance('service_revenue'), 0.001);
        $this->assertEqualsWithDelta(160.0, $this->balance('vat_output'), 0.001);
        $this->assertEqualsWithDelta(1250.0, $this->balance('cogs'), 0.001);
        $this->assertEqualsWithDelta(-1250.0, $this->balance('inventory'), 0.001);
        $this->assertAllEntriesBalance();

        // VAT register: one row per category, walk-in counterparty.
        $rows = VatTransaction::query()->where('document_number', $sale->number)->get()->keyBy('tax_category');
        $this->assertCount(3, $rows);
        $this->assertEqualsWithDelta(1000.0, (float) $rows['standard']->taxable_amount, 0.001);
        $this->assertEqualsWithDelta(160.0, (float) $rows['standard']->vat_amount, 0.001);
        $this->assertEqualsWithDelta(690.0, (float) $rows['zero_rated']->taxable_amount, 0.001);
        $this->assertEqualsWithDelta(200.0, (float) $rows['exempt']->taxable_amount, 0.001);
        $this->assertSame('Walk-in customer', $rows['standard']->counterparty_name);
        $this->assertSame(VatTransaction::OUTPUT, $rows['standard']->direction);

        // Stock
        $this->assertEqualsWithDelta(18.0, $this->oil->quantityAt($this->main->id), 0.001);
        $this->assertEqualsWithDelta(17.0, $this->flour->quantityAt($this->main->id), 0.001);

        // Payments and M-Pesa matching
        $this->assertCount(2, $sale->payments);
        $mpesa = MpesaTransaction::query()->where('trans_id', 'SGR7AB12CD')->firstOrFail();
        $this->assertSame(MpesaTransaction::STATUS_MATCHED, $mpesa->status);
        $this->assertSame('manual', $mpesa->source);
        $this->assertSame($sale->id, (int) $mpesa->matched_id);

        // The same M-Pesa code cannot pay a second sale.
        try {
            app(CheckoutService::class)->complete([['product_id' => $this->flour->id, 'quantity' => 1]], [
                ['method' => 'mpesa', 'amount' => 230, 'reference' => 'SGR7AB12CD'],
            ], null, $shift);
            $this->fail('M-Pesa code reused.');
        } catch (PosException $e) {
            $this->assertStringContainsString('already been used', $e->getMessage());
        }
    }

    public function test_tax_receipt_snapshots_customer_pin(): void
    {
        $shift = $this->shop();
        $customer = \Modules\CRM\Models\Customer::create(['name' => 'Acme Ltd', 'kra_pin' => 'p051234567x', 'type' => 'business']);

        $sale = app(CheckoutService::class)->complete([['product_id' => $this->oil->id, 'quantity' => 1]], [
            ['method' => 'card', 'amount' => 580, 'reference' => '123456'],
        ], $customer, $shift);

        $this->assertSame('P051234567X', $sale->customer_kra_pin);
        $this->assertSame('Acme Ltd', $sale->customer_name);
        $this->assertSame('P051234567X', VatTransaction::query()->where('document_number', $sale->number)->value('counterparty_pin'));
        $this->assertEqualsWithDelta(580.0, $this->balance('card_clearing'), 0.001);

        $this->expectException(PosException::class);
        app(CheckoutService::class)->complete([['product_id' => $this->oil->id, 'quantity' => 1]], [
            ['method' => 'cash', 'amount' => 580],
        ], null, $shift, null, ['customer_kra_pin' => 'BADPIN']);
    }

    public function test_insufficient_stock_is_rejected_and_nothing_is_recorded(): void
    {
        $shift = $this->shop();

        try {
            app(CheckoutService::class)->complete([['product_id' => $this->oil->id, 'quantity' => 25]], [
                ['method' => 'cash', 'amount' => 20000],
            ], null, $shift);
            $this->fail('Sold more than in stock.');
        } catch (InsufficientStockException $e) {
            $this->assertStringContainsString('Cooking Oil 1L', $e->getMessage());
        }

        $this->assertSame(0, Sale::query()->count());
        $this->assertEqualsWithDelta(0.0, $this->balance('cash_on_hand'), 0.001);
        $this->assertEqualsWithDelta(20.0, $this->oil->quantityAt($this->main->id), 0.001);
    }

    public function test_negative_stock_allowed_when_setting_is_on(): void
    {
        $shift = $this->shop();
        app(\Modules\Core\Services\Settings::class)->set('pos.allow_negative_stock', true);

        app(CheckoutService::class)->complete([['product_id' => $this->oil->id, 'quantity' => 22]], [
            ['method' => 'cash', 'amount' => 12760],
        ], null, $shift);

        $this->assertEqualsWithDelta(-2.0, $this->oil->quantityAt($this->main->id), 0.001);
    }

    public function test_underpayment_and_non_cash_overpayment_are_rejected(): void
    {
        $shift = $this->shop();

        try {
            app(CheckoutService::class)->complete($this->cart(), [['method' => 'cash', 'amount' => 2000]], null, $shift);
            $this->fail('Underpayment accepted.');
        } catch (PosException $e) {
            $this->assertStringContainsString('short of the total', $e->getMessage());
        }

        try {
            app(CheckoutService::class)->complete($this->cart(), [['method' => 'card', 'amount' => 2100]], null, $shift);
            $this->fail('Card overpayment accepted.');
        } catch (PosException $e) {
            $this->assertStringContainsString('Only cash can be overpaid', $e->getMessage());
        }

        $this->assertSame(0, Sale::query()->count());
    }

    public function test_double_submit_with_same_client_uuid_records_one_sale(): void
    {
        $shift = $this->shop();
        $uuid = (string) Str::uuid();
        $cart = [['product_id' => $this->oil->id, 'quantity' => 1]];

        $first = app(CheckoutService::class)->complete($cart, [['method' => 'cash', 'amount' => 1000]], null, $shift, $uuid);
        $second = app(CheckoutService::class)->complete($cart, [['method' => 'cash', 'amount' => 1000]], null, $shift, $uuid);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Sale::query()->count());
        $this->assertEqualsWithDelta(580.0, $this->balance('cash_on_hand'), 0.001);
        $this->assertEqualsWithDelta(19.0, $this->oil->quantityAt($this->main->id), 0.001);
    }

    public function test_discount_above_limit_needs_supervisor(): void
    {
        $this->shop();
        $cashier = User::create(['name' => 'Jane Cashier', 'email' => 'jane@shop.test', 'password' => 'secret-password']);
        $cashier->assignRole('Cashier');
        $this->actingAs($cashier);

        $register = \Modules\POS\Models\PosRegister::create(['name' => 'Till 2', 'code' => 't2', 'location_id' => $this->main->id]);
        $shift = app(ShiftService::class)->open($register, 0);

        // 10% is within the default limit.
        $sale = app(CheckoutService::class)->complete([['product_id' => $this->oil->id, 'quantity' => 1, 'discount_percent' => 10]], [
            ['method' => 'cash', 'amount' => 522],
        ], null, $shift);
        $this->assertEqualsWithDelta(522.0, (float) $sale->total, 0.001);
        $this->assertEqualsWithDelta(58.0, (float) $sale->discount_total, 0.001);

        try {
            app(CheckoutService::class)->complete([['product_id' => $this->oil->id, 'quantity' => 1, 'discount_percent' => 15]], [
                ['method' => 'cash', 'amount' => 600],
            ], null, $shift);
            $this->fail('Cashier gave 15% discount.');
        } catch (PosException $e) {
            $this->assertStringContainsString('above the 10% limit', $e->getMessage());
        }

        // A lowered unit price counts as a discount too.
        $this->expectException(PosException::class);
        app(CheckoutService::class)->complete([['product_id' => $this->oil->id, 'quantity' => 1, 'unit_price' => 400]], [
            ['method' => 'cash', 'amount' => 400],
        ], null, $shift);
    }

    public function test_cannot_sell_on_a_closed_shift(): void
    {
        $shift = $this->shop();
        app(ShiftService::class)->close($shift, 1000);

        $this->expectException(PosException::class);
        app(CheckoutService::class)->complete([['product_id' => $this->oil->id, 'quantity' => 1]], [['method' => 'cash', 'amount' => 580]], null, $shift);
    }
}
