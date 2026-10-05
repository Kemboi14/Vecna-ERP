<?php

namespace Tests\Feature\POS;

use Modules\POS\Exceptions\PosException;
use Modules\POS\Models\PosShift;
use Modules\POS\Services\CheckoutService;
use Modules\POS\Services\ShiftService;

class ShiftServiceTest extends PosTestCase
{
    public function test_only_one_open_shift_per_register_and_cashier(): void
    {
        $shift = $this->setUpShop();

        $this->assertSame(PosShift::STATUS_OPEN, $shift->status);
        $this->assertStringStartsWith('SHF-', $shift->number);

        try {
            app(ShiftService::class)->open($this->register, 500);
            $this->fail('A second shift on the same register was opened.');
        } catch (PosException $e) {
            $this->assertStringContainsString('already has an open shift', $e->getMessage());
        }
    }

    public function test_close_with_shortage_posts_expense_and_with_overage_posts_other_income(): void
    {
        $shift = $this->setUpShop();
        $product = $this->stockedProduct(['name' => 'Soap', 'sku' => 'soap', 'selling_price' => 116, 'tax_category' => 'standard'], 10, 60);

        app(CheckoutService::class)->complete(
            [['product_id' => $product->id, 'quantity' => 2]],
            [['method' => 'cash', 'amount' => 300]],
            null, $shift,
        );

        $this->assertEqualsWithDelta(1232.0, app(ShiftService::class)->expectedCash($shift), 0.001);

        $closed = app(ShiftService::class)->close($shift, 1200, 'Short count');

        $this->assertSame(PosShift::STATUS_CLOSED, $closed->status);
        $this->assertEqualsWithDelta(232.0, (float) $closed->cash_sales, 0.001);
        $this->assertEqualsWithDelta(1232.0, (float) $closed->expected_cash, 0.001);
        $this->assertEqualsWithDelta(-32.0, (float) $closed->variance, 0.001);
        $this->assertNotNull($closed->variance_journal_entry_id);
        $this->assertEqualsWithDelta(32.0, $this->balance('general_expense'), 0.001);
        // Cash sale 232 less 32 shortage.
        $this->assertEqualsWithDelta(200.0, $this->balance('cash_on_hand'), 0.001);
        $this->assertSame(1, $closed->z_report['sales_count']);
        $this->assertEqualsWithDelta(232.0, $closed->z_report['payments']['cash']['amount'], 0.001);
        $this->assertEqualsWithDelta(32.0, $closed->z_report['vat_by_category']['standard']['vat'], 0.001);
        $this->assertSame('Soap', $closed->z_report['top_items'][0]['description']);

        $this->expectException(PosException::class);
        app(ShiftService::class)->close($closed, 1200);
    }

    public function test_overage_is_other_income_and_exact_count_posts_nothing(): void
    {
        $shift = $this->setUpShop();
        $closed = app(ShiftService::class)->close($shift, 1050);

        $this->assertEqualsWithDelta(50.0, (float) $closed->variance, 0.001);
        $this->assertEqualsWithDelta(50.0, $this->balance('other_income'), 0.001);
        $this->assertEqualsWithDelta(50.0, $this->balance('cash_on_hand'), 0.001);

        $next = app(ShiftService::class)->open($this->register, 1000);
        $closedExact = app(ShiftService::class)->close($next, 1000);
        $this->assertNull($closedExact->variance_journal_entry_id);
        $this->assertEqualsWithDelta(0.0, (float) $closedExact->variance, 0.001);
        $this->assertAllEntriesBalance();
    }
}
