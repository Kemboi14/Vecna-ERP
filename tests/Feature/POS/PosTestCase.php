<?php

namespace Tests\Feature\POS;

use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Services\Ledger;
use Modules\Inventory\Models\Location;
use Modules\Inventory\Models\Product;
use Modules\Inventory\Services\InventoryService;
use Modules\POS\Models\PosRegister;
use Modules\POS\Models\PosShift;
use Modules\POS\Services\ShiftService;
use Tests\TestCase;

abstract class PosTestCase extends TestCase
{
    protected ?array $tenantModules = ['Inventory', 'Finance', 'CRM', 'POS'];

    protected Location $main;

    protected PosRegister $register;

    protected function setUpShop(): PosShift
    {
        $this->enterTenant();
        $this->main = Location::query()->where('code', 'MAIN')->firstOrFail();
        $this->register = PosRegister::create(['name' => 'Till 1', 'code' => 't1', 'location_id' => $this->main->id]);

        return app(ShiftService::class)->open($this->register, 1000);
    }

    protected function stockedProduct(array $attributes, float $quantity, float $unitCost): Product
    {
        $product = Product::create($attributes);
        app(InventoryService::class)->receive($product, $this->main, $quantity, $unitCost);

        return $product->fresh();
    }

    protected function balance(string $account): float
    {
        app(Ledger::class)->flush();

        return app(Ledger::class)->account($account)->balance();
    }

    protected function assertAllEntriesBalance(): void
    {
        foreach (JournalEntry::query()->with('lines')->get() as $entry) {
            $this->assertEqualsWithDelta((float) $entry->lines->sum('debit'), (float) $entry->lines->sum('credit'), 0.001, "Entry {$entry->number} does not balance");
        }
    }
}
