<?php

namespace Tests\Feature\Inventory;

use Modules\Finance\Services\Ledger;
use Modules\Inventory\Exceptions\InsufficientStockException;
use Modules\Inventory\Models\Location;
use Modules\Inventory\Models\Product;
use Modules\Inventory\Models\StockAdjustment;
use Modules\Inventory\Models\StockTransfer;
use Modules\Inventory\Services\InventoryService;
use Tests\TestCase;

class InventoryServiceTest extends TestCase
{
    protected ?array $tenantModules = ['Inventory', 'Finance', 'CRM'];

    protected function product(array $attributes = []): Product
    {
        return Product::create($attributes + [
            'name' => 'Maize Flour 2kg', 'sku' => 'mf-2kg', 'selling_price' => 230, 'tax_category' => 'zero_rated',
        ]);
    }

    public function test_receipts_update_moving_average_cost_and_issues_use_it(): void
    {
        $this->enterTenant();
        $service = app(InventoryService::class);
        $main = Location::query()->where('code', 'MAIN')->firstOrFail();
        $product = $this->product();

        $service->receive($product, $main, 10, 150);
        $service->receive($product, $main, 10, 170);

        $this->assertSame('MF-2KG', $product->fresh()->sku);
        $this->assertEqualsWithDelta(160.0, (float) $product->fresh()->cost_price, 0.0001);

        $movement = $service->issue($product->fresh(), $main, 4, 'sale');

        $this->assertEqualsWithDelta(-640.0, (float) $movement->total_cost, 0.001);
        $this->assertEqualsWithDelta(16.0, $product->fresh()->quantityAt($main->id), 0.001);
        $this->assertEqualsWithDelta(2560.0, $service->valuation(), 0.001);
    }

    public function test_issue_beyond_available_stock_is_rejected(): void
    {
        $this->enterTenant();
        $main = Location::query()->where('code', 'MAIN')->firstOrFail();
        $product = $this->product();
        app(InventoryService::class)->receive($product, $main, 2, 100);

        $this->expectException(InsufficientStockException::class);
        app(InventoryService::class)->issue($product, $main, 3);
    }

    public function test_posted_adjustment_moves_stock_and_posts_balanced_ledger_entry(): void
    {
        $this->enterTenant();
        $main = Location::query()->where('code', 'MAIN')->firstOrFail();
        $product = $this->product();

        $adjustment = StockAdjustment::create([
            'number' => InventoryService::nextAdjustmentNumber(),
            'location_id' => $main->id,
            'adjustment_date' => today(),
            'reason' => 'opening_stock',
        ]);
        $adjustment->items()->create(['product_id' => $product->id, 'quantity' => 50, 'unit_cost' => 120]);

        app(InventoryService::class)->postAdjustment($adjustment);

        $ledger = app(Ledger::class);
        $this->assertSame(StockAdjustment::STATUS_POSTED, $adjustment->fresh()->status);
        $this->assertEqualsWithDelta(6000.0, $ledger->account('inventory')->balance(), 0.001);
        $this->assertEqualsWithDelta(6000.0, $ledger->account('opening_balance_equity')->balance(), 0.001);

        $writeOff = StockAdjustment::create([
            'number' => InventoryService::nextAdjustmentNumber(),
            'location_id' => $main->id,
            'adjustment_date' => today(),
            'reason' => 'damage',
        ]);
        $writeOff->items()->create(['product_id' => $product->id, 'quantity' => -5]);
        app(InventoryService::class)->postAdjustment($writeOff);

        $this->assertEqualsWithDelta(5400.0, $ledger->account('inventory')->balance(), 0.001);
        $this->assertEqualsWithDelta(600.0, $ledger->account('inventory_adjustments')->balance(), 0.001);
        $this->assertEqualsWithDelta(5400.0, app(InventoryService::class)->valuation(), 0.001);
    }

    public function test_transfer_moves_quantity_between_locations(): void
    {
        $this->enterTenant();
        $main = Location::query()->where('code', 'MAIN')->firstOrFail();
        $store = Location::create(['name' => 'Back Store', 'code' => 'store', 'type' => 'warehouse', 'parent_id' => $main->id]);
        $product = $this->product();
        app(InventoryService::class)->receive($product, $main, 8, 100);

        $transfer = StockTransfer::create([
            'number' => InventoryService::nextTransferNumber(),
            'from_location_id' => $main->id,
            'to_location_id' => $store->id,
            'transfer_date' => today(),
        ]);
        $transfer->items()->create(['product_id' => $product->id, 'quantity' => 3]);

        app(InventoryService::class)->completeTransfer($transfer);

        $this->assertEqualsWithDelta(5.0, $product->quantityAt($main->id), 0.001);
        $this->assertEqualsWithDelta(3.0, $product->quantityAt($store->id), 0.001);
        $this->assertSame($main->id, $store->branchId());
        $this->assertEqualsWithDelta(800.0, app(InventoryService::class)->valuation(), 0.001);
    }
}
