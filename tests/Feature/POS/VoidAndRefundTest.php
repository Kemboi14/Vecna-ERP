<?php

namespace Tests\Feature\POS;

use App\Models\User;
use Modules\Finance\Models\MpesaTransaction;
use Modules\Finance\Models\VatTransaction;
use Modules\Inventory\Models\Product;
use Modules\POS\Exceptions\PosException;
use Modules\POS\Models\PosShift;
use Modules\POS\Models\Sale;
use Modules\POS\Services\CheckoutService;
use Modules\POS\Services\RefundService;
use Modules\POS\Services\ShiftService;
use Modules\POS\Services\VoidService;

class VoidAndRefundTest extends PosTestCase
{
    protected Product $oil;

    protected Product $flour;

    protected function sell(PosShift $shift, array $payments = [['method' => 'cash', 'amount' => 1850]]): Sale
    {
        return app(CheckoutService::class)->complete([
            ['product_id' => $this->oil->id, 'quantity' => 2],
            ['product_id' => $this->flour->id, 'quantity' => 3],
        ], $payments, null, $shift);
    }

    protected function shop(): PosShift
    {
        $shift = $this->setUpShop();
        $this->oil = $this->stockedProduct(['name' => 'Cooking Oil 1L', 'sku' => 'oil-1l', 'selling_price' => 580, 'tax_category' => 'standard'], 20, 400);
        $this->flour = $this->stockedProduct(['name' => 'Maize Flour 2kg', 'sku' => 'mf-2kg', 'selling_price' => 230, 'tax_category' => 'zero_rated'], 20, 150);

        return $shift;
    }

    public function test_void_reverses_ledger_vat_stock_and_releases_mpesa(): void
    {
        $shift = $this->shop();
        $sale = $this->sell($shift, [
            ['method' => 'mpesa', 'amount' => 1000, 'reference' => 'QWE1234567'],
            ['method' => 'cash', 'amount' => 850],
        ]);

        $voided = app(VoidService::class)->void($sale, 'Wrong items rung up');

        $this->assertSame(Sale::STATUS_VOIDED, $voided->status);
        $this->assertNotNull($voided->voided_at);

        foreach (['cash_on_hand', 'mpesa', 'sales_revenue', 'vat_output', 'cogs', 'inventory'] as $account) {
            $this->assertEqualsWithDelta(0.0, $this->balance($account), 0.001, "{$account} not reversed");
        }

        $this->assertAllEntriesBalance();
        $this->assertEqualsWithDelta(0.0, (float) VatTransaction::query()->sum('vat_amount'), 0.001);
        $this->assertEqualsWithDelta(0.0, (float) VatTransaction::query()->sum('taxable_amount'), 0.001);
        $this->assertEqualsWithDelta(20.0, $this->oil->quantityAt($this->main->id), 0.001);
        $this->assertEqualsWithDelta(20.0, $this->flour->quantityAt($this->main->id), 0.001);
        $this->assertSame(MpesaTransaction::STATUS_UNMATCHED, MpesaTransaction::query()->where('trans_id', 'QWE1234567')->value('status'));

        // Released code can pay the corrected sale.
        $again = $this->sell($shift, [
            ['method' => 'mpesa', 'amount' => 1000, 'reference' => 'QWE1234567'],
            ['method' => 'cash', 'amount' => 850],
        ]);
        $this->assertEqualsWithDelta(1000.0, $this->balance('mpesa'), 0.001);

        // Voided shift cash excluded from the cash-up.
        $this->assertEqualsWithDelta(1850.0, app(ShiftService::class)->expectedCash($shift), 0.001);
        $this->assertSame(1, app(ShiftService::class)->zReport($shift)['voids']['count']);

        $this->expectException(PosException::class);
        app(VoidService::class)->void($voided, 'again');
    }

    public function test_cashier_without_void_permission_cannot_void(): void
    {
        $shift = $this->shop();
        $sale = $this->sell($shift);

        $cashier = User::create(['name' => 'Jane Cashier', 'email' => 'jane@shop.test', 'password' => 'secret-password']);
        $cashier->assignRole('Cashier');
        $this->actingAs($cashier);

        $this->expectException(PosException::class);
        $this->expectExceptionMessage('permission');
        app(VoidService::class)->void($sale, 'Customer changed mind');
    }

    public function test_partial_refund_restocks_and_posts_returns(): void
    {
        $shift = $this->shop();
        $sale = $this->sell($shift);
        $oilLine = $sale->items->firstWhere('product_id', $this->oil->id);
        $flourLine = $sale->items->firstWhere('product_id', $this->flour->id);

        $refund = app(RefundService::class)->refund($sale, [$oilLine->id => 1, $flourLine->id => 1], 'cash', 'Damaged packaging');

        $this->assertStringStartsWith('PRF-', $refund->number);
        $this->assertEqualsWithDelta(810.0, (float) $refund->total, 0.001);
        $this->assertEqualsWithDelta(730.0, (float) $refund->subtotal, 0.001);
        $this->assertEqualsWithDelta(80.0, (float) $refund->vat_total, 0.001);
        $this->assertEqualsWithDelta(550.0, (float) $refund->cost_total, 0.001);

        $sale->refresh();
        $this->assertSame(Sale::STATUS_PARTIALLY_REFUNDED, $sale->status);
        $this->assertEqualsWithDelta(810.0, (float) $sale->refunded_total, 0.001);

        $this->assertEqualsWithDelta(1040.0, $this->balance('cash_on_hand'), 0.001);
        $this->assertEqualsWithDelta(730.0, $this->balance('sales_returns'), 0.001);
        $this->assertEqualsWithDelta(80.0, $this->balance('vat_output'), 0.001);
        $this->assertEqualsWithDelta(1250.0 - 550.0, $this->balance('cogs'), 0.001);
        $this->assertEqualsWithDelta(-700.0, $this->balance('inventory'), 0.001);
        $this->assertAllEntriesBalance();

        $this->assertEqualsWithDelta(19.0, $this->oil->quantityAt($this->main->id), 0.001);
        $this->assertEqualsWithDelta(18.0, $this->flour->quantityAt($this->main->id), 0.001);

        $credit = VatTransaction::query()->where('document_number', $refund->number)->where('tax_category', 'standard')->firstOrFail();
        $this->assertEqualsWithDelta(-80.0, (float) $credit->vat_amount, 0.001);

        // Expected cash reduced by the cash refund.
        $this->assertEqualsWithDelta(1000 + 1850 - 810, app(ShiftService::class)->expectedCash($shift), 0.001);

        // Cannot return more than remains; cannot void once refunded.
        try {
            app(RefundService::class)->refund($sale, [$oilLine->id => 2], 'cash', 'Too many');
            $this->fail('Over-refund accepted.');
        } catch (PosException $e) {
            $this->assertStringContainsString('can still be returned', $e->getMessage());
        }

        try {
            app(VoidService::class)->void($sale, 'Try void');
            $this->fail('Voided a refunded sale.');
        } catch (PosException $e) {
            $this->assertStringContainsString('has refunds', $e->getMessage());
        }

        // Return the rest: sale fully refunded, stock and cost back to zero.
        app(RefundService::class)->refund($sale->fresh(), [$oilLine->id => 1, $flourLine->id => 2], 'mpesa', 'Returned all', 'RVS1234567');
        $this->assertSame(Sale::STATUS_REFUNDED, $sale->fresh()->status);
        $this->assertEqualsWithDelta(0.0, $this->balance('vat_output'), 0.001);
        $this->assertEqualsWithDelta(0.0, $this->balance('cogs'), 0.001);
        $this->assertEqualsWithDelta(0.0, $this->balance('inventory'), 0.001);
        $this->assertEqualsWithDelta(1690.0, $this->balance('sales_returns'), 0.001);
        $this->assertEqualsWithDelta(20.0, $this->oil->quantityAt($this->main->id), 0.001);
    }
}
