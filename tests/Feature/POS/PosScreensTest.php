<?php

namespace Tests\Feature\POS;

use Livewire\Livewire;
use Modules\POS\Http\Livewire\PosTerminal;
use Modules\POS\Models\Sale;
use Modules\POS\Services\CheckoutService;

class PosScreensTest extends PosTestCase
{
    protected function url(string $path): string
    {
        return 'http://' . $this->tenant()->domains()->value('domain') . $path;
    }

    public function test_terminal_sells_with_split_payment(): void
    {
        $shift = $this->setUpShop();
        $product = $this->stockedProduct(['name' => 'Sugar 1kg', 'sku' => 'sug-1', 'barcode' => '6001234567890', 'selling_price' => 180], 10, 120);

        $component = Livewire::test(PosTerminal::class)
            ->assertSet('shiftId', $shift->id)
            ->set('search', '6001234567890')
            ->call('scan')
            ->call('increment', 0)
            ->assertSet('cart.0.quantity', 2)
            ->set('payMethod', 'mpesa')
            ->set('payAmount', '200')
            ->set('payReference', 'ABC1234567')
            ->call('addPayment')
            ->call('quickCash', 200)
            ->assertSee('Sugar 1kg')
            ->call('complete')
            ->assertSet('cart', [])
            ->assertDispatched('pos-print-receipt');

        $sale = Sale::query()->firstOrFail();
        $this->assertEqualsWithDelta(360.0, (float) $sale->total, 0.001);
        $this->assertEqualsWithDelta(40.0, (float) $sale->change_due, 0.001);
        $this->assertSame($sale->id, $component->get('lastSaleId'));
    }

    public function test_terminal_shows_open_shift_gate_and_hold_recall(): void
    {
        $this->setUpShop();
        app(\Modules\POS\Services\ShiftService::class)->close(\Modules\POS\Models\PosShift::query()->firstOrFail(), 1000);
        $product = $this->stockedProduct(['name' => 'Bread', 'sku' => 'bread', 'selling_price' => 65, 'tax_category' => 'zero_rated'], 10, 50);

        Livewire::test(PosTerminal::class)
            ->assertSee('Open a shift to start selling')
            ->set('registerId', $this->register->id)
            ->set('openingFloat', '500')
            ->call('openShift')
            ->call('addProduct', $product->id)
            ->call('hold')
            ->assertSet('cart', [])
            ->call('recall', 0)
            ->assertSet('cart.0.name', 'Bread');
    }
}
