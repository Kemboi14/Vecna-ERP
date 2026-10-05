<?php

namespace Tests\Feature\POS;

use Modules\POS\Services\CheckoutService;
use Modules\POS\Services\RefundService;
use Modules\POS\Services\VoidService;

/**
 * Renders the Filament screens over HTTP on the tenant domain. Runs every module's migrations,
 * because the panel navigation queries other modules' tables.
 */
class PosFilamentScreensTest extends PosTestCase
{
    protected ?array $tenantModules = null;

    protected function url(string $path): string
    {
        return 'http://' . $this->tenant()->domains()->value('domain') . $path;
    }

    public function test_filament_screens_and_receipt_render(): void
    {
        $shift = $this->setUpShop();
        $product = $this->stockedProduct(['name' => 'Tea Leaves', 'sku' => 'tea', 'selling_price' => 116], 10, 70);
        $customer = \Modules\CRM\Models\Customer::create(['name' => 'Acme Ltd', 'kra_pin' => 'P051234567X']);
        $sale = app(CheckoutService::class)->complete([['product_id' => $product->id, 'quantity' => 2]], [['method' => 'cash', 'amount' => 500]], $customer, $shift);
        app(RefundService::class)->refund($sale, [$sale->items->first()->id => 1], 'cash', 'Wrong flavour');

        $this->get($this->url('/app/pos/receipts/' . $sale->id))
            ->assertOk()
            ->assertSee($sale->number)
            ->assertSee('P051234567X')
            ->assertSee('Thank you for shopping with us!');

        foreach (['/app/pos-terminal', '/app/sales/' . $sale->id, '/app/pos-shifts/' . $shift->id, '/app/pos-registers/create'] as $path) {
            $this->get($this->url($path))->assertOk();
        }

        $this->get($this->url('/app/pos-shifts/' . $shift->id))->assertSee('X-report')->assertSee('Tea Leaves');

        // Table pages paginate with Number::format, which needs ext-intl (absent in the test PHP build).
        if (extension_loaded('intl')) {
            foreach (['/app/sales', '/app/pos-shifts', '/app/pos-registers'] as $path) {
                $this->get($this->url($path))->assertOk();
            }
        }

        $other = app(CheckoutService::class)->complete([['product_id' => $product->id, 'quantity' => 1]], [['method' => 'cash', 'amount' => 116]], null, $shift);
        app(VoidService::class)->void($other, 'Test void');
        $this->get($this->url('/app/pos/receipts/' . $other->id))->assertOk()->assertSee('VOIDED');
    }

    public function test_view_page_actions_void_refund_and_close_shift(): void
    {
        $shift = $this->setUpShop();
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('app'));
        $product = $this->stockedProduct(['name' => 'Tea Leaves', 'sku' => 'tea', 'selling_price' => 116], 10, 70);
        $first = app(CheckoutService::class)->complete([['product_id' => $product->id, 'quantity' => 3]], [['method' => 'cash', 'amount' => 348]], null, $shift);
        $second = app(CheckoutService::class)->complete([['product_id' => $product->id, 'quantity' => 1]], [['method' => 'cash', 'amount' => 116]], null, $shift);

        \Livewire\Livewire::test(\Modules\POS\Filament\Resources\SaleResource\Pages\ViewSale::class, ['record' => $first->id])
            ->callAction('refund', ['quantities' => [$first->items->first()->id => 1], 'method' => 'cash', 'reason' => 'Damaged'])
            ->assertHasNoActionErrors();
        $this->assertSame(\Modules\POS\Models\Sale::STATUS_PARTIALLY_REFUNDED, $first->fresh()->status);

        \Livewire\Livewire::test(\Modules\POS\Filament\Resources\SaleResource\Pages\ViewSale::class, ['record' => $second->id])
            ->callAction('void', ['reason' => 'Rang twice'])
            ->assertHasNoActionErrors();
        $this->assertTrue($second->fresh()->isVoided());

        \Livewire\Livewire::test(\Modules\POS\Filament\Resources\PosShiftResource\Pages\ViewPosShift::class, ['record' => $shift->id])
            ->callAction('close', ['counted_cash' => 1232])
            ->assertHasNoActionErrors();
        $closed = $shift->fresh();
        $this->assertFalse($closed->isOpen());
        // 1000 float + 348 cash sale - 116 cash refund = 1232.
        $this->assertEqualsWithDelta(0.0, (float) $closed->variance, 0.001);
    }
}
