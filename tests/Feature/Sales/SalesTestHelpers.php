<?php

namespace Tests\Feature\Sales;

use Modules\CRM\Models\Customer;
use Modules\Finance\Models\Account;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Services\Ledger;
use Modules\Inventory\Models\Location;
use Modules\Inventory\Models\Product;
use Modules\Inventory\Services\InventoryService;
use Modules\Sales\Models\Invoice;
use Modules\Sales\Services\InvoiceService;

trait SalesTestHelpers
{
    protected function main(): Location
    {
        return Location::query()->where('code', 'MAIN')->firstOrFail();
    }

    protected function customer(array $attributes = []): Customer
    {
        return Customer::create($attributes + [
            'name' => 'Acme Supplies Ltd', 'kra_pin' => 'p051234567x', 'address' => 'Moi Avenue', 'city' => 'Nairobi',
        ]);
    }

    /** A stock product with $qty on hand at $cost (ex VAT) in MAIN. */
    protected function stockProduct(string $sku, float $price, string $category, float $qty = 0, float $cost = 0): Product
    {
        $product = Product::create(['name' => "Product {$sku}", 'sku' => $sku, 'selling_price' => $price, 'tax_category' => $category]);

        if ($qty > 0) {
            app(InventoryService::class)->receive($product, $this->main(), $qty, $cost);
        }

        return $product->fresh();
    }

    protected function serviceProduct(): Product
    {
        return Product::create(['name' => 'Installation', 'sku' => 'SRV-INST', 'type' => 'service', 'selling_price' => 5800, 'tax_category' => 'standard']);
    }

    protected function issuedInvoice(Customer $customer, array $lines, array $header = []): Invoice
    {
        $service = app(InvoiceService::class);

        return $service->issue($service->saveDraft($header + ['customer_id' => $customer->id, 'prices_include_vat' => true], $lines));
    }

    protected function balance(string $key): float
    {
        return app(Ledger::class)->account($key)->balance();
    }

    protected function assertLedgerBalanced(): void
    {
        foreach (JournalEntry::query()->with('lines')->get() as $entry) {
            $this->assertTrue($entry->isBalanced(), "Entry {$entry->number} does not balance");
        }
    }

    /** Every account back to zero (ignoring stock opening entries made outside the ledger). */
    protected function assertTrialBalanceZero(array $keys): void
    {
        foreach ($keys as $key) {
            $this->assertEqualsWithDelta(0.0, $this->balance($key), 0.001, "Account {$key} is not zero");
        }
    }
}
